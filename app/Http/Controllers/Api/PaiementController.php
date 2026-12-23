<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Etudiant, Paiement};
use App\Services\PaiementService;
use Illuminate\Support\Facades\DB;

class PaiementController extends Controller
{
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
            return ['solde' => $service->solde($etudiant)];
        });
    }
}
