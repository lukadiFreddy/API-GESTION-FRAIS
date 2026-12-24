<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{AnneeAcademique, Etudiant};
use App\Services\PaiementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EtudiantController extends Controller
{
    private array $identite = [
        'nom' => 'required|string|max:100',
        'postnom' => 'nullable|string|max:100',
        'prenom' => 'nullable|string|max:100',
        'sexe' => 'required|in:M,F',
        'telephone' => ['nullable', 'regex:/^\+243\d{9}$/'],
    ];

    private array $inscription = [
        'promotion_id' => 'required|exists:promotions,id,active,1', // une promotion désactivée n'accepte plus d'inscription
        'statut' => 'required|in:nouveau,ancien',
    ];

    private array $messages = ['telephone.regex' => 'Le téléphone doit avoir 9 chiffres après +243.'];

    public function index(Request $r)
    {
        $r->validate([
            'statut' => 'nullable|in:nouveau,ancien',
            'du' => 'nullable|date',
            'au' => 'nullable|date',
        ]);
        $mots = preg_split('/\s+/', $r->string('q')->trim(), -1, PREG_SPLIT_NO_EMPTY);

        return Etudiant::with('inscriptions.promotion', 'inscriptions.annee')
            // Chaque mot doit se trouver dans le nom, le postnom, le prénom ou le matricule
            ->where(function ($query) use ($mots) {
                foreach ($mots as $mot) {
                    $query->whereAny(['nom', 'postnom', 'prenom', 'matricule'], 'like', "%$mot%");
                }
            })
            // Ces filtres portent sur l'inscription de l'année active, pas sur celles des années passées
            ->when(array_filter($r->only('promotion_id', 'statut', 'du', 'au')),
                fn ($query) => $query->whereHas('inscriptions', fn ($i) => $i
                    ->whereRelation('annee', 'active', true)
                    ->when($r->promotion_id, fn ($q, $promotion) => $q->where('promotion_id', $promotion))
                    ->when($r->statut, fn ($q, $statut) => $q->where('statut', $statut))
                    ->when($r->du, fn ($q, $du) => $q->whereDate('created_at', '>=', $du))
                    ->when($r->au, fn ($q, $au) => $q->whereDate('created_at', '<=', $au))))
            ->orderBy('nom')->orderBy('postnom')->orderBy('prenom')->orderBy('id')
            ->paginate(20);
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->identite + $this->inscription, $this->messages);
        $annee = AnneeAcademique::where('active', true)->firstOrFail();

        return DB::transaction(function () use ($d, $annee) {
            $e = Etudiant::create(collect($d)->only(array_keys($this->identite))->all()
                + ['matricule' => Str::random(20)]);
            $e->update(['matricule' => sprintf('ISIPA-%s-%05d', substr($annee->libelle, 0, 4), $e->id)]);
            $e->inscriptions()->create(['annee_academique_id' => $annee->id,
                'promotion_id' => $d['promotion_id'], 'statut' => $d['statut']]);
            return $e->load('inscriptions');
        });
    }

    public function show(Etudiant $etudiant, PaiementService $service)
    {
        return ['etudiant' => $etudiant->load('paiements'), 'solde' => $service->solde($etudiant),
            'carte' => $etudiant->cartes()->where('active', true)->first()];
    }

    public function update(Request $r, Etudiant $etudiant)
    {
        $etudiant->update($r->validate($this->identite, $this->messages));
        return $etudiant;
    }

    public function inscrire(Request $r, Etudiant $etudiant, PaiementService $service)
    {
        $d = $r->validate($this->inscription + ['annee_academique_id' => 'required|exists:annees_academiques,id']);
        abort_if($etudiant->inscriptions()->where('annee_academique_id', $d['annee_academique_id'])->exists(),
            422, 'Étudiant déjà inscrit pour cette année.');

        DB::transaction(function () use ($d, $etudiant, $service) {
            $etudiant->inscriptions()->create($d);
            $service->recalculer($etudiant);
        });
        return $service->solde($etudiant);
    }
}
