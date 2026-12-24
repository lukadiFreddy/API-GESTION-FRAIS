<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Etudiant, Journal, Message, Paiement};
use App\Services\PaiementService;
use Illuminate\Support\Facades\DB;

class PaiementController extends Controller
{
    /** Historique : recherche, état, période, 20 paiements par page et le total reçu. */
    public function index(Request $r)
    {
        $r->validate([
            'etat' => 'nullable|in:valide,annule',
            'du' => 'nullable|date',
            'au' => 'nullable|date',
        ]);
        $mots = preg_split('/\s+/', $r->string('q')->trim(), -1, PREG_SPLIT_NO_EMPTY);

        $paiements = Paiement::query()
            // Chaque mot doit se trouver dans le numéro du bordereau ou l'identité de l'étudiant
            ->where(function ($query) use ($mots) {
                foreach ($mots as $mot) {
                    $query->where(fn ($q) => $q->where('numero_bordereau', 'like', "%$mot%")
                        ->orWhereHas('etudiant', fn ($e) => $e
                            ->whereAny(['nom', 'postnom', 'prenom', 'matricule'], 'like', "%$mot%")));
                }
            })
            ->when($r->etat === 'valide', fn ($query) => $query->whereNull('annule_le'))
            ->when($r->etat === 'annule', fn ($query) => $query->whereNotNull('annule_le'))
            ->when($r->du, fn ($query, $du) => $query->where('date_operation', '>=', $du))
            ->when($r->au, fn ($query, $au) => $query->where('date_operation', '<=', $au));

        // Un paiement annulé ne compte jamais dans le total
        $recu = (float) (clone $paiements)->whereNull('annule_le')->sum('montant');

        $page = $paiements
            ->with('etudiant:id,matricule,nom,postnom,prenom', 'agent:id,name', 'annulateur:id,name')
            ->orderByDesc('date_operation')->orderByDesc('id')
            ->paginate(20);

        return $page->toArray() + ['recu' => $recu];
    }

    public function store(Request $r, PaiementService $service)
    {
        $d = $r->validate([
            'etudiant_id' => 'required|exists:etudiants,id',
            'numero_bordereau' => 'required|string|max:30|unique:paiements,numero_actif',
            'montant' => 'required|numeric|min:0.01',
            'date_operation' => 'required|date',
            'date_valeur' => 'nullable|date',
            'motif' => 'nullable|string|max:255',
            'remettant' => 'nullable|string|max:255',
            'image' => 'nullable|image|mimes:jpg,png|max:8192',
        ], ['numero_bordereau.unique' => 'Ce bordereau a déjà été enregistré.']);
        unset($d['image']);

        return DB::transaction(function () use ($d, $r, $service) {
            $etudiant = Etudiant::lockForUpdate()->findOrFail($d['etudiant_id']);
            $paiement = Paiement::create($d + ['user_id' => $r->user()->id]);
            if ($r->hasFile('image')) {
                $paiement->update(['image' => $r->file('image')->store('bordereaux', 'local')]);
            }
            $service->recalculer($etudiant);
            Journal::noter('paiements', 'ajout', 'Paiement enregistré : '.$this->resume($paiement, $etudiant));
            return ['paiement' => $paiement, 'solde' => $service->solde($etudiant)];
        });
    }

    public function annuler(Request $r, Paiement $paiement, PaiementService $service)
    {
        $d = $r->validate(['motif_annulation' => 'required|string|min:5|max:255']);
        abort_if($paiement->annule_le !== null, 422, 'Paiement déjà annulé.');

        return DB::transaction(function () use ($d, $r, $paiement, $service) {
            $etudiant = Etudiant::lockForUpdate()->findOrFail($paiement->etudiant_id);
            $paiement->update($d + ['annule_le' => now(), 'annule_par' => $r->user()->id]);
            $service->recalculer($etudiant);
            Journal::noter('paiements', 'annulation',
                'Paiement annulé : '.$this->resume($paiement, $etudiant).". Raison : {$d['motif_annulation']}");
            Message::alerter(collect([$paiement->agent]), 'Un de vos paiements est annulé',
                "{$r->user()->name} a annulé ce paiement : {$this->resume($paiement, $etudiant)}. Raison : {$d['motif_annulation']}",
                '/paiements/historique?q='.urlencode($paiement->numero_bordereau), true);
            return ['solde' => $service->solde($etudiant)];
        });
    }

    private function resume(Paiement $paiement, Etudiant $etudiant): string
    {
        return Journal::dollars($paiement->montant).", bordereau $paiement->numero_bordereau, {$etudiant->identite()}";
    }
}
