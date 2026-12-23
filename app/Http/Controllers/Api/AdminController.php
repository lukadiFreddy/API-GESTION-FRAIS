<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{AnneeAcademique, Etudiant, Frais, Promotion};
use App\Services\PaiementService;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function referentiels()
    {
        return [
            'annees' => AnneeAcademique::orderBy('libelle')->get(),
            'promotions' => Promotion::orderBy('code')->get(),
            'frais' => Frais::all(),
        ];
    }

    public function creerAnnee(Request $r)
    {
        $d = $r->validate(['libelle' => ['required', 'regex:/^\d{4}-\d{4}$/', 'unique:annees_academiques']]);

        return DB::transaction(function () use ($d) {
            $derniere = AnneeAcademique::orderByDesc('libelle')->first();
            $annee = AnneeAcademique::create($d);
            // Copie les montants de la dernière année, modifiables ensuite
            foreach (Frais::where('annee_academique_id', $derniere?->id)->get() as $f) {
                Frais::create(['annee_academique_id' => $annee->id, 'promotion_id' => $f->promotion_id,
                    'type' => $f->type, 'montant' => $f->montant]);
            }
            return $annee;
        });
    }

    /** Les nouveaux étudiants sont inscrits dans l'année active : il n'y en a qu'une à la fois. */
    public function activerAnnee(AnneeAcademique $annee)
    {
        DB::transaction(function () use ($annee) {
            AnneeAcademique::whereKeyNot($annee->id)->update(['active' => false]);
            $annee->update(['active' => true]);
        });
        return $annee;
    }

    public function modifierFrais(Request $r, Frais $frais, PaiementService $service)
    {
        $d = $r->validate(['montant' => 'required|numeric|min:0.01']);

        DB::transaction(function () use ($d, $frais, $service) {
            $frais->update($d);
            Etudiant::whereHas('inscriptions', fn ($q) => $q
                ->where('annee_academique_id', $frais->annee_academique_id)
                ->where('promotion_id', $frais->promotion_id))
                ->get()->each(fn ($e) => $service->recalculer($e));
        });
        return $frais;
    }
}
