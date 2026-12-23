<?php
namespace App\Services;

use Illuminate\Support\Facades\{Log, Process};

class BordereauService
{
    private const MOIS = ['janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12];

    /** Lit la photo d'un bordereau. Un champ illisible vaut null : l'agent le complète à la main. */
    public function lire(string $image): array
    {
        // --psm 1 : Tesseract cherche lui-même le sens de la page
        $resultat = Process::timeout(60)->run([
            config('gestion.tesseract'), $image, 'stdout', '-l', 'fra', '--psm', '1',
        ]);
        if ($resultat->failed()) {
            Log::error('Lecture du bordereau impossible : '.$resultat->errorOutput());
            abort(503, 'La lecture automatique ne fonctionne pas. Remplissez le formulaire à la main.');
        }

        return $this->analyser($resultat->output());
    }

    public function analyser(string $texte): array
    {
        return [
            'numero_bordereau' => $this->trouver('/BORDEREAU.*?\bN\s*\W{0,3}\s*(\d{4,12})\b/iu', $texte),
            'montant' => $this->montant($texte),
            'devise' => $this->devise($texte),
            'date_operation' => $this->dateEnLettres($texte),
            'date_valeur' => $this->dateEnChiffres($texte),
            'motif' => $this->trouver('/^\W*Motif\s*:?\s+(.+)$/imu', $texte),
            'remettant' => $this->trouver('/^\W*Remettant\s*:?\s+(.+)$/imu', $texte),
        ];
    }

    private function trouver(string $modele, string $texte): ?string
    {
        if (! preg_match($modele, $texte, $m)) {
            return null;
        }
        // Enlève les traits et taches lus comme des signes autour du texte
        $valeur = preg_replace('/^[^\p{L}\d]+|[^\p{L}\d]+$/u', '', $m[1]);

        return $valeur === '' ? null : mb_substr($valeur, 0, 255);
    }

    /** Le montant figure deux fois sur le bordereau : s'il diffère, on préfère ne rien proposer. */
    private function montant(string $texte): ?float
    {
        $nombre = '(\d[\d .,]*?)\s*(?:USD|CDF)\b';
        $montants = array_filter([
            $this->nombre($this->trouver('/Montant\s+vers\S*\s*:?\s*'.$nombre.'/iu', $texte)),
            $this->nombre($this->trouver('/\d{6,}\s*-\s*\d+\s*:\s*'.$nombre.'/iu', $texte)),
        ]);

        return count(array_unique($montants)) === 1 ? reset($montants) : null;
    }

    /** 1.250,50 et 1 250.50 deviennent 1250.5 ; 1.250 devient 1250. */
    private function nombre(?string $valeur): ?float
    {
        if ($valeur === null) {
            return null;
        }
        $valeur = rtrim(str_replace(' ', '', $valeur), '.,');
        $centimes = preg_match('/[.,](\d{1,2})$/', $valeur, $m) ? $m[1] : '';
        $entier = $centimes === '' ? $valeur : substr($valeur, 0, -strlen($centimes) - 1);

        return (float) (preg_replace('/\D/', '', $entier).'.'.($centimes ?: '0'));
    }

    private function devise(string $texte): ?string
    {
        preg_match_all('/\d\s*(USD|CDF)\b/i', $texte, $m);
        $devises = array_unique(array_map('strtoupper', $m[1]));

        return count($devises) === 1 ? reset($devises) : null;
    }

    private function dateEnLettres(string $texte): ?string
    {
        if (! preg_match('/\bLe\s+(\d{1,2})\s+(\p{L}+)\s+(\d{4})\b/iu', $texte, $m)) {
            return null;
        }
        $mois = strtr(mb_strtolower($m[2]), ['é' => 'e', 'è' => 'e', 'û' => 'u']);

        return $this->date($m[3], self::MOIS[$mois] ?? 0, $m[1]);
    }

    private function dateEnChiffres(string $texte): ?string
    {
        return preg_match('/valeur\s+du\s+(\d{1,2})\s*\/\s*(\d{1,2})\s*\/\s*(\d{4})/iu', $texte, $m)
            ? $this->date($m[3], $m[2], $m[1]) : null;
    }

    private function date(string $annee, int|string $mois, string $jour): ?string
    {
        return checkdate((int) $mois, (int) $jour, (int) $annee)
            ? sprintf('%04d-%02d-%02d', $annee, $mois, $jour) : null;
    }
}
