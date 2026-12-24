<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\{CarbonImmutable, CarbonPeriodImmutable};
use Illuminate\Http\Request;
use App\Models\{AnneeAcademique, Carte, Etudiant, Frais, Inscription, Paiement, Promotion, Repartition, Role, User};

class TableauDeBordController extends Controller
{
    /** Les inscriptions de l'année active. */
    public function etudiants(Request $r)
    {
        $periode = $this->periode($r);
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $inscriptions = $this->inscriptions($annee);
        $enRegle = $inscriptions->where('en_regle', true);

        $promotions = Promotion::orderBy('code')->get();
        $codes = $promotions->pluck('code', 'id');
        $parPromotion = $inscriptions->countBy('promotion_id');
        $nouveaux = $inscriptions->where('statut', 'nouveau')->countBy('promotion_id');

        return [
            'annee' => $annee->libelle,
            'total' => $inscriptions->count(),
            'nouveaux' => $inscriptions->where('statut', 'nouveau')->count(),
            'anciens' => $inscriptions->where('statut', 'ancien')->count(),
            'femmes' => $inscriptions->where('etudiant.sexe', 'F')->count(),
            'hommes' => $inscriptions->where('etudiant.sexe', 'M')->count(),
            'en_regle' => $enRegle->count(),
            // Situation des paiements : les trois groupes donnent le total
            'soldes' => $inscriptions->where('situation', 'solde')->count(),
            'partiels' => $inscriptions->where('situation', 'partiel')->count(),
            'sans_paiement' => $inscriptions->where('situation', 'aucun')->count(),
            // Une promotion désactivée n'apparaît que si elle a encore des étudiants cette année
            'promotions' => $promotions->filter(fn ($p) => $p->active || $parPromotion->has($p->id))
                ->map(fn ($p) => [
                    'code' => $p->code,
                    'total' => $parPromotion[$p->id] ?? 0,
                    'nouveaux' => $nouveaux[$p->id] ?? 0,
                ])->values(),
            'periode' => $periode,
            'evolution' => $this->evolution($periode, Inscription::where('annee_academique_id', $annee->id), 'created_at'),
            'derniers' => $inscriptions->take(5)->map(fn ($i) => [
                'id' => $i->etudiant->id,
                'matricule' => $i->etudiant->matricule,
                'nom' => $this->nom($i->etudiant),
                'promotion' => $codes[$i->promotion_id],
                'date' => $i->created_at,
            ])->values(),
        ];
    }

    /** Ce qui est attendu et reçu pour l'année active, et les paiements de la période choisie. */
    public function paiements(Request $r)
    {
        $periode = $this->periode($r);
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

        $deLaPeriode = Paiement::whereBetween('date_operation', [$periode['du'], $periode['au']]);
        $valides = (clone $deLaPeriode)->whereNull('annule_le');
        $annules = (clone $deLaPeriode)->whereNotNull('annule_le');

        return [
            'annee' => $annee->libelle,
            'attendu' => round((float) $attendus->sum('montant'), 2),
            'recu' => round((float) $recus->sum('montant'), 2),
            'promotions' => $promotions->filter(fn ($p) => $effectifs->contains('promotion_id', $p->id))
                ->map(fn ($p) => ['code' => $p->code] + $ligne('promotion_id', $p->id))->values(),
            'frais' => collect($types)->map(fn ($type) => ['type' => $type] + $ligne('type', $type)),
            'periode' => $periode + [
                'recu' => (float) (clone $valides)->sum('montant'),
                'nombre' => (clone $valides)->count(),
                'annules' => (clone $annules)->count(),
                'montant_annule' => (float) (clone $annules)->sum('montant'),
            ],
            'evolution' => $this->evolution($periode, $valides, 'date_operation', 'montant'),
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
    public function cartes(Request $r)
    {
        $periode = $this->periode($r);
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
                    'a_delivrer' => $aDelivrer->where('promotion_id', $id)->count(),
                    'total' => $inscriptions->where('promotion_id', $id)->count(),
                ])->values(),
            // Une carte remplacée compte aussi : elle a bien été créée ce jour-là
            'periode' => $periode,
            'evolution' => $this->evolution($periode, Carte::query(), 'created_at'),
            'remplacees' => Carte::where('active', false)->count(),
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
            ->withSum('repartitions as total_paye', 'montant')
            ->orderByDesc('id')->get()
            ->each(function ($i) use ($dus) {
                $montant = fn ($type) => $dus["$i->promotion_id-$type"] ?? 0;
                $entree = $montant($i->statut === 'nouveau' ? 'inscription' : 'reinscription');
                $total = $entree + $montant('tranche1') + $montant('tranche2');
                $paye = (float) $i->total_paye;

                $i->en_regle = $entree > 0 && (float) $i->entree_payee >= $entree;
                $i->situation = match (true) {
                    $paye <= 0 => 'aucun',
                    round($paye, 2) >= round($total, 2) => 'solde',
                    default => 'partiel',
                };
            });
    }

    /** État de la configuration : ce qui est en place et ce qui reste à régler. */
    public function parametres(Request $r)
    {
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $promotions = Promotion::with(['frais' => fn ($q) => $q->where('annee_academique_id', $annee->id)])
            ->orderBy('code')->get();
        $comptes = User::with('role')->withMax('tokens as derniere_activite', 'last_used_at')->get();
        $proteges = $comptes->filter(fn ($u) => $u->actif && $u->peut('parametres.gerer', 'utilisateurs.gerer'));
        $total = fn ($p, $entree) => (float) $p->frais->whereIn('type', [$entree, 'tranche1', 'tranche2'])->sum('montant');

        return [
            'annee' => $annee->libelle,
            'annees' => AnneeAcademique::count(),
            'promotions_actives' => $promotions->where('active', true)->count(),
            'promotions_inactives' => $promotions->where('active', false)->count(),
            // Il faut 4 montants par promotion, sinon le solde des étudiants est faux
            'sans_montants' => $promotions->filter(fn ($p) => $p->active && $p->frais->count() < 4)->pluck('code')->values(),
            'montants' => $promotions->where('active', true)->map(fn ($p) => [
                'code' => $p->code,
                'nouveau' => $total($p, 'inscription'),
                'ancien' => $total($p, 'reinscription'),
            ])->values(),
            'comptes_actifs' => $comptes->where('actif', true)->count(),
            'comptes_inactifs' => $comptes->where('actif', false)->count(),
            'connectes' => $comptes->filter(fn ($u) => $u->derniere_activite >= today()->toDateTimeString())->count(),
            'roles' => $comptes->groupBy('role.nom')->map(fn ($liste, $nom) => [
                'nom' => $nom,
                'actifs' => $liste->where('actif', true)->count(),
                'inactifs' => $liste->where('actif', false)->count(),
            ])->sortByDesc(fn ($x) => $x['actifs'] + $x['inactifs'])->values(),
            'nombre_roles' => Role::count(),
            'telephones' => $proteges->where('otp_actif', true)->count(),
            'telephones_attendus' => $proteges->count(),
            // Les noms des collègues : seulement pour ceux qui gèrent les comptes
            'activites' => $r->user()->peut('utilisateurs.gerer')
                ? $comptes->whereNotNull('derniere_activite')->sortByDesc('derniere_activite')->take(6)
                    ->map(fn ($u) => ['id' => $u->id, 'nom' => $u->name, 'role' => $u->role->nom, 'date' => $u->derniere_activite])->values()
                : null,
        ];
    }

    /** Période demandée (du, au), sinon les 6 derniers mois. Au-delà de 45 jours, on compte par mois. */
    private function periode(Request $r): array
    {
        $r->validate([
            'du' => 'nullable|date_format:Y-m-d|required_with:au',
            'au' => 'nullable|date_format:Y-m-d|required_with:du|after_or_equal:du',
        ], [
            'au.after_or_equal' => 'La date « Au » doit venir après la date « Du ».',
            '*' => 'Choisissez les deux dates de la période.',
        ]);
        $au = $r->au ? CarbonImmutable::parse($r->au) : CarbonImmutable::today();
        $du = $r->du ? CarbonImmutable::parse($r->du) : $au->startOfMonth()->subMonths(5);
        abort_if($du->diffInYears($au) > 5, 422, 'La période ne peut pas dépasser 5 ans.');

        return ['du' => $du->toDateString(), 'au' => $au->toDateString(),
            'pas' => $du->diffInDays($au) <= 45 ? 'jour' : 'mois'];
    }

    /** Un point par jour ou par mois ; un jour sans rien apparaît quand même, avec 0. */
    private function evolution(array $periode, $requete, string $date, ?string $somme = null): array
    {
        $jour = $periode['pas'] === 'jour';
        $valeurs = (clone $requete)->whereDate($date, '>=', $periode['du'])->whereDate($date, '<=', $periode['au'])
            ->selectRaw("date_format($date, ?) as point, ".($somme ? "sum($somme)" : 'count(*)').' as valeur',
                [$jour ? '%Y-%m-%d' : '%Y-%m-01'])
            ->groupBy('point')->pluck('valeur', 'point');

        $debut = CarbonImmutable::parse($periode['du']);
        $points = [];
        foreach (CarbonPeriodImmutable::create($jour ? $debut : $debut->startOfMonth(), $jour ? '1 day' : '1 month', $periode['au']) as $p) {
            $points[] = ['date' => $p->toDateString(), 'valeur' => (float) ($valeurs[$p->toDateString()] ?? 0)];
        }

        return $points;
    }

    private function nom(Etudiant $e): string
    {
        return implode(' ', array_filter([$e->nom, $e->postnom, $e->prenom]));
    }
}
