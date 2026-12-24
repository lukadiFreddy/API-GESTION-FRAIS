<?php
namespace App\Services;

use App\Models\Paiement;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

/** Compare le relevé de la banque (Excel .xlsx ou CSV) aux paiements enregistrés. Rien n'est modifié. */
class ReleveService
{
    private const MAX_LIGNES = 5000;

    /**
     * Titres reconnus pour chaque colonne, du plus précis au plus large, sans accent ni majuscule.
     * Si le relevé de l'ISIPA utilise un autre titre, il suffit de l'ajouter ici.
     */
    private const COLONNES = [
        'numero' => ['bordereau', 'reference', 'piece', 'ref'],
        'montant' => ['credit', 'montant'],
        'date' => ['date operation', 'date de l operation', 'date'],
        'libelle' => ['libelle', 'motif', 'remettant', 'description'],
    ];

    public function __construct(private BordereauService $bordereaux) {}

    public function comparer(UploadedFile $fichier): array
    {
        [$lignes, $ignorees] = $this->lignes($this->lire($fichier));
        abort_if(! $lignes, 422, 'Aucune ligne du relevé n’a à la fois un numéro de bordereau et un montant.');

        $paiements = Paiement::with('etudiant:id,matricule,nom,postnom,prenom')->orderBy('id')->get()
            ->groupBy(fn ($p) => $this->cle($p->numero_bordereau));
        $vus = [];
        $resultat = [];
        foreach ($lignes as $ligne) {
            $cle = $this->cle($ligne['numero']);
            $memes = $paiements->get($cle, collect());
            $paiement = $memes->firstWhere('annule_le', null) ?? $memes->last();
            $statut = match (true) {
                isset($vus[$cle]) => 'double',
                ! $paiement => 'non_enregistre',
                $paiement->annule_le !== null => 'annule',
                (int) round($paiement->montant * 100) !== (int) round($ligne['montant'] * 100) => 'montant',
                default => 'conforme',
            };
            $vus[$cle] = true;
            $resultat[] = $ligne + ['statut' => $statut, 'paiement' => $paiement ? $this->resume($paiement) : null];
        }

        // Un paiement de la même période que la banque ne connaît pas : bordereau à contrôler
        $dates = array_filter(array_column($lignes, 'date'));
        [$du, $au] = $dates ? [min($dates), max($dates)] : [null, null];
        $absents = $paiements->flatten(1)
            ->filter(fn ($p) => $p->annule_le === null && ! isset($vus[$this->cle($p->numero_bordereau)])
                && $du && $p->date_operation >= $du && $p->date_operation <= $au)
            ->map(fn ($p) => [
                'ligne' => null, 'numero' => $p->numero_bordereau, 'montant' => null, 'date' => $p->date_operation,
                'libelle' => null, 'statut' => 'absent', 'paiement' => $this->resume($p),
            ]);

        return ['du' => $du, 'au' => $au, 'ignorees' => $ignorees, 'lignes' => [...$resultat, ...$absents->values()]];
    }

    private function resume(Paiement $p): array
    {
        return ['numero' => $p->numero_bordereau, 'montant' => (float) $p->montant, 'date' => $p->date_operation,
            'etudiant' => Str::before($p->etudiant->identite(), ' ('), 'matricule' => $p->etudiant->matricule];
    }

    /** « 0008013 », « 8013 » et « 80-13 » désignent le même bordereau. */
    private function cle(string $numero): string
    {
        return 'n'.ltrim(preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($numero))), '0');
    }

    /** Trouve la ligne des titres, puis garde les lignes qui ont un numéro et un montant reçu. */
    private function lignes(array $rangees): array
    {
        $colonnes = null;
        $lignes = [];
        $ignorees = 0;
        foreach ($rangees as $i => $rangee) {
            if (! $colonnes) {
                $trouvees = $this->colonnes($rangee);
                $colonnes = isset($trouvees['numero'], $trouvees['montant']) ? $trouvees : null;
                continue;
            }
            $texte = fn ($champ) => trim((string) ($rangee[$colonnes[$champ] ?? -1] ?? ''));
            if (trim(implode('', $rangee)) === '') {
                continue;
            }
            $montant = $this->montant($texte('montant'));
            if ($montant <= 0 || $this->cle($texte('numero')) === 'n') {
                $ignorees++; // total, solde, retrait…
                continue;
            }
            $lignes[] = [
                'ligne' => $i + 1,
                'numero' => mb_substr($texte('numero'), 0, 60),
                'montant' => $montant,
                'date' => $this->date($texte('date')),
                'libelle' => mb_substr($texte('libelle'), 0, 255) ?: null,
            ];
            abort_if(count($lignes) > self::MAX_LIGNES, 422, 'Le relevé dépasse '.self::MAX_LIGNES.' lignes : envoyez-le en plusieurs fichiers.');
        }
        abort_unless($colonnes, 422,
            'Colonnes introuvables. Le relevé doit avoir une colonne « Numéro du bordereau » et une colonne « Montant ».');

        return [$lignes, $ignorees];
    }

    private function colonnes(array $rangee): array
    {
        $titres = array_map(fn ($t) => trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii((string) $t)))), $rangee);
        $trouvees = [];
        foreach (self::COLONNES as $champ => $mots) {
            foreach ($mots as $mot) {
                foreach ($titres as $colonne => $titre) {
                    if (! isset($trouvees[$champ]) && ! in_array($colonne, $trouvees, true)
                        && preg_match('/\b'.$mot.'\b/', $titre)) {
                        $trouvees[$champ] = $colonne;
                    }
                }
            }
        }

        return $trouvees;
    }

    private function montant(string $valeur): float
    {
        if (preg_match('/^-?\d+(\.\d+)?(E-?\d+)?$/i', $valeur) && ! preg_match('/^\d{1,3}\.\d{3}$/', $valeur)) {
            return round((float) $valeur, 2); // nombre d'Excel
        }

        return preg_match('/[-(]/', $valeur) ? 0 : $this->bordereaux->nombre(preg_replace('/[^\d.,]/', '', $valeur));
    }

    private function date(string $valeur): ?string
    {
        if (is_numeric($valeur) && $valeur > 20000 && $valeur < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $valeur)->toDateString(); // date d'Excel
        }
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})\b#', $valeur, $m)) {
            [$jour, $mois, $annee] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $valeur, $m)) {
            [$annee, $mois, $jour] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        $annee += $annee < 100 ? 2000 : 0;

        return checkdate($mois, $jour, $annee) ? sprintf('%04d-%02d-%02d', $annee, $mois, $jour) : null;
    }

    /** Toutes les cases du fichier : une liste de lignes, chacune étant une liste de textes. */
    private function lire(UploadedFile $fichier): array
    {
        $chemin = $fichier->getRealPath();

        // Un fichier .xlsx est une archive ZIP, qui commence toujours par « PK »
        return file_get_contents($chemin, false, null, 0, 2) === 'PK' ? $this->lireExcel($chemin) : $this->lireCsv($chemin);
    }

    private function lireCsv(string $chemin): array
    {
        $texte = file_get_contents($chemin);
        abort_if(str_contains($texte, "\0"), 422, 'Fichier illisible. Enregistrez le relevé en Excel (.xlsx) ou en CSV.');
        // Excel en français enregistre souvent en Windows-1252, avec des points-virgules
        $texte = mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
        $texte = preg_replace('/^\x{FEFF}/u', '', $texte);
        $separateur = collect([';', "\t", ','])->sortByDesc(fn ($s) => substr_count($texte, $s))->first();

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $texte);
        rewind($flux);
        $rangees = [];
        while (($rangee = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            $rangees[] = $rangee;
        }

        return $rangees;
    }

    private function lireExcel(string $chemin): array
    {
        $zip = new ZipArchive;
        abort_unless($zip->open($chemin) === true, 422, 'Fichier Excel illisible. Enregistrez-le à nouveau en .xlsx.');
        $partagees = [];
        foreach ($this->xml($zip, 'xl/sharedStrings.xml')?->si ?? [] as $si) {
            $partagees[] = $this->texte($si);
        }
        $feuille = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))
            ->filter(fn ($nom) => preg_match('#^xl/worksheets/sheet\d+\.xml$#', $nom))->sort(SORT_NATURAL)->first();
        $xml = $feuille ? $this->xml($zip, $feuille) : null;
        $zip->close();
        abort_unless($xml, 422, 'Fichier Excel illisible. Enregistrez-le à nouveau en .xlsx.');

        $rangees = [];
        foreach ($xml->sheetData->row ?? [] as $row) {
            $rangee = [];
            foreach ($row->c ?? [] as $c) {
                $type = (string) $c['t'];
                $rangee[$this->colonne((string) $c['r'], count($rangee))] = match ($type) {
                    's' => $partagees[(int) $c->v] ?? '',
                    'inlineStr' => $this->texte($c->is),
                    default => (string) $c->v,
                };
            }
            // Excel saute les lignes vides : on garde le vrai numéro de ligne
            $rangees[((int) $row['r'] ?: count($rangees) + 1) - 1] = $rangee;
        }

        return $rangees;
    }

    private function xml(ZipArchive $zip, string $nom): ?\SimpleXMLElement
    {
        $infos = $zip->statName($nom);
        if (! $infos) {
            return null;
        }
        abort_if($infos['size'] > 30_000_000, 422, 'Le relevé est trop grand : envoyez-le en plusieurs fichiers.');

        return @simplexml_load_string($zip->getFromName($nom), options: LIBXML_NONET) ?: null;
    }

    /** Un texte peut être coupé en morceaux de mise en forme différente. */
    private function texte(\SimpleXMLElement $element): string
    {
        $texte = (string) $element->t;
        foreach ($element->r ?? [] as $morceau) {
            $texte .= $morceau->t;
        }

        return $texte;
    }

    /** « C12 » est dans la 3e colonne, donc 2. */
    private function colonne(string $case, int $defaut): int
    {
        $lettres = preg_replace('/[^A-Z]/', '', $case);
        $n = 0;
        foreach (str_split($lettres) as $lettre) {
            $n = $n * 26 + ord($lettre) - 64;
        }

        return $lettres === '' ? $defaut : $n - 1;
    }
}
