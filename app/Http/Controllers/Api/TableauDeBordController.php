<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Carte, Etudiant, Frais, Inscription, Paiement, Promotion, Repartition};

class TableauDeBordController extends Controller
{
    /** Les inscriptions de l'année active. */
    public function etudiants()
    {
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $inscriptions = $this->inscriptions($annee);
        $enRegle = $inscriptions->where('en_regle', true);

        $promotions = Promotion::orderBy('code')->get();
        $codes = $promotions->pluck('code', 'id');
        $parPromotion = $inscriptions->countBy('promotion_id');

        return [
            'annee' => $annee->libelle,
            'total' => $inscriptions->count(),
            'nouveaux' => $inscriptions->where('statut', 'nouveau')->count(),
            'anciens' => $inscriptions->where('statut', 'ancien')->count(),
            'femmes' => $inscriptions->where('etudiant.sexe', 'F')->count(),
            'hommes' => $inscriptions->where('etudiant.sexe', 'M')->count(),
            'en_regle' => $enRegle->count(),
            // Une promotion retirée n'apparaît que si elle a encore des étudiants cette année
            'promotions' => $promotions->filter(fn ($p) => $p->active || $parPromotion->has($p->id))
                ->map(fn ($p) => ['code' => $p->code, 'total' => $parPromotion[$p->id] ?? 0])->values(),
            'derniers' => $inscriptions->take(5)->map(fn ($i) => [
                'id' => $i->etudiant->id,
                'matricule' => $i->etudiant->matricule,
                'nom' => $this->nom($i->etudiant),
                'promotion' => $codes[$i->promotion_id],
                'date' => $i->created_at,
            ])->values(),
        ];
    }

    /** Ce qui est attendu et reçu pour l'année active, et les paiements des 6 derniers mois. */
    public function paiements()
    {
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $promotions = Promotion::orderBy('code')->get();
        $types = ['inscription', 'reinscription', 'tranche1', 'tranche2'];

        // Attendu : montant de chaque frais x nombre d'étudiants qui le doivent
        $effectifs = Inscription::where('annee_academique_id', $annee->id)
            ->selectRaw('promotion_id, statut, count(*) as total')->groupBy('promotion_id', 'statut')->get();
        $attendus = Frais::where('annee_academique_id', $annee->id)->get()->map(function ($f) use ($effectifs) {
            $statut = ['inscription' => 'nouveau', 'reinscription' => 'ancien'][$f->type] ?? null;
            $nombre = $effectifs->where('promotion_id', $f->promotion_id)
                ->when($statut, fn ($e) => $e->where('statut', $statut))->sum('total');
            return ['promotion_id' => $f->promotion_id, 'type' => $f->type, 'montant' => $f->montant * $nombre];
        });

        // Reçu : ce que les paiements valides ont couvert (un paiement annulé n'a plus de répartition)
        $recus = Repartition::join('inscriptions', 'inscriptions.id', '=', 'repartitions.inscription_id')
            ->where('inscriptions.annee_academique_id', $annee->id)
            ->selectRaw('inscriptions.promotion_id, repartitions.type, sum(repartitions.montant) as montant')
            ->groupBy('inscriptions.promotion_id', 'repartitions.type')->get();

        $ligne = fn ($cle, $valeur) => [
            'attendu' => round((float) $attendus->where($cle, $valeur)->sum('montant'), 2),
            'recu' => round((float) $recus->where($cle, $valeur)->sum('montant'), 2),
        ];

        $debut = now()->startOfMonth()->subMonths(5);
        $parMois = Paiement::whereNull('annule_le')->where('date_operation', '>=', $debut->toDateString())
            ->selectRaw("date_format(date_operation, '%Y-%m') as mois, sum(montant) as montant, count(*) as nombre")
            ->groupBy('mois')->get()->keyBy('mois');

        return [
            'annee' => $annee->libelle,
            'attendu' => round((float) $attendus->sum('montant'), 2),
            'recu' => round((float) $recus->sum('montant'), 2),
            'promotions' => $promotions->filter(fn ($p) => $effectifs->contains('promotion_id', $p->id))
                ->map(fn ($p) => ['code' => $p->code] + $ligne('promotion_id', $p->id))->values(),
            'frais' => collect($types)->map(fn ($type) => ['type' => $type] + $ligne('type', $type)),
            // Un mois sans paiement apparaît quand même, avec 0
            'mois' => collect(range(0, 5))->map(function ($n) use ($debut, $parMois) {
                $mois = $debut->copy()->addMonths($n)->format('Y-m');
                return ['mois' => "$mois-01", 'montant' => (float) ($parMois[$mois]->montant ?? 0),
                    'nombre' => $parMois[$mois]->nombre ?? 0];
            }),
            'derniers' => Paiement::whereNull('annule_le')->with('etudiant:id,nom,postnom,prenom')
                ->orderByDesc('id')->limit(5)->get()->map(fn ($p) => [
                    'id' => $p->id,
                    'etudiant_id' => $p->etudiant_id,
                    'nom' => $this->nom($p->etudiant),
                    'numero_bordereau' => $p->numero_bordereau,
                    'montant' => (float) $p->montant,
                    'date' => $p->date_operation,
                ]),
        ];
    }

    /** Cartes délivrées et étudiants qui attendent la leur, pour l'année active. */
    public function cartes()
    {
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $inscriptions = $this->inscriptions($annee);
        $codes = Promotion::orderBy('code')->pluck('code', 'id');
        $cartes = Carte::where('active', true)->whereIn('etudiant_id', $inscriptions->pluck('etudiant_id'))
            ->orderByDesc('id')->get();

        $avecCarte = $inscriptions->whereIn('etudiant_id', $cartes->pluck('etudiant_id'));
        $sansCarte = $inscriptions->whereNotIn('etudiant_id', $cartes->pluck('etudiant_id'));
        $aDelivrer = $sansCarte->where('en_regle', true);
        $parEtudiant = $inscriptions->keyBy('etudiant_id');

        $ligne = fn ($i) => [
            'id' => $i->etudiant_id,
            'matricule' => $i->etudiant->matricule,
            'nom' => $this->nom($i->etudiant),
            'promotion' => $codes[$i->promotion_id],
        ];

        return [
            'annee' => $annee->libelle,
            'total' => $inscriptions->count(),
            'delivrees' => $avecCarte->count(),
            'a_delivrer' => $aDelivrer->count(),
            'non_autorisees' => $sansCarte->where('en_regle', false)->count(),
            'promotions' => $codes->filter(fn ($code, $id) => $inscriptions->contains('promotion_id', $id))
                ->map(fn ($code, $id) => [
                    'code' => $code,
                    'delivrees' => $avecCarte->where('promotion_id', $id)->count(),
                    'total' => $inscriptions->where('promotion_id', $id)->count(),
                ])->values(),
            // Les premiers inscrits attendent depuis le plus longtemps
            'attente' => $aDelivrer->reverse()->take(8)->map($ligne)->values(),
            'dernieres' => $cartes->take(5)->map(fn ($c) => $ligne($parEtudiant[$c->etudiant_id])
                + ['date' => $c->created_at])->values(),
        ];
    }

    /** Inscriptions de l'année, les plus récentes d'abord, avec en_regle : même règle que pour la carte. */
    private function inscriptions(AnneeAcademique $annee)
    {
        $dus = Frais::where('annee_academique_id', $annee->id)->get()
            ->mapWithKeys(fn ($f) => ["$f->promotion_id-$f->type" => (float) $f->montant]);

        return Inscription::where('annee_academique_id', $annee->id)
            ->with('etudiant:id,matricule,nom,postnom,prenom,sexe')
            ->withSum(['repartitions as entree_payee' => fn ($q) => $q
                ->whereIn('type', ['inscription', 'reinscription'])], 'montant')
            ->orderByDesc('id')->get()
            ->each(function ($i) use ($dus) {
                $du = $dus[$i->promotion_id.'-'.($i->statut === 'nouveau' ? 'inscription' : 'reinscription')] ?? 0;
                $i->en_regle = $du > 0 && (float) $i->entree_payee >= $du;
            });
    }

    private function nom(Etudiant $e): string
    {
        return implode(' ', array_filter([$e->nom, $e->postnom, $e->prenom]));
    }
}
