<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Frais, Inscription, Promotion};

class TableauDeBordController extends Controller
{
    /** Les inscriptions de l'année active. */
    public function etudiants()
    {
        $annee = AnneeAcademique::where('active', true)->firstOrFail();
        $dus = Frais::where('annee_academique_id', $annee->id)->get()
            ->mapWithKeys(fn ($f) => ["$f->promotion_id-$f->type" => (float) $f->montant]);

        $inscriptions = Inscription::where('annee_academique_id', $annee->id)
            ->with('etudiant:id,matricule,nom,postnom,prenom,sexe')
            ->withSum(['repartitions as entree_payee' => fn ($q) => $q
                ->whereIn('type', ['inscription', 'reinscription'])], 'montant')
            ->orderByDesc('id')->get();

        // Même règle que pour la carte : l'inscription ou la réinscription est entièrement payée
        $enRegle = $inscriptions->filter(function ($i) use ($dus) {
            $du = $dus[$i->promotion_id.'-'.($i->statut === 'nouveau' ? 'inscription' : 'reinscription')] ?? 0;
            return $du > 0 && (float) $i->entree_payee >= $du;
        });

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
                'nom' => trim("{$i->etudiant->nom} {$i->etudiant->postnom} {$i->etudiant->prenom}"),
                'promotion' => $codes[$i->promotion_id],
                'date' => $i->created_at,
            ])->values(),
        ];
    }
}
