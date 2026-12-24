<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Frais, Promotion};
use App\Services\PaiementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FraisController extends Controller
{
    /** Les promotions avec leurs montants et leurs étudiants de cette année. */
    public function index(AnneeAcademique $annee)
    {
        $deCetteAnnee = fn ($q) => $q->where('annee_academique_id', $annee->id);

        return Promotion::withCount(['inscriptions' => $deCetteAnnee])
            ->with(['frais' => $deCetteAnnee])->orderBy('code')->get();
    }

    /** Fixe les 4 montants d'une promotion pour cette année et refait les soldes. */
    public function update(Request $r, AnneeAcademique $annee, Promotion $promotion, PaiementService $service)
    {
        $d = $r->validate(Frais::regles('required'));
        DB::transaction(fn () => $service->fixerMontants($annee->id, $promotion->id, $d['montants']));

        return response()->noContent();
    }
}
