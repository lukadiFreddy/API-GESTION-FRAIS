<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Frais, Journal, Promotion};
use App\Services\PaiementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    private const MESSAGES = ['code.unique' => 'Cette promotion existe déjà.'];

    /** Les promotions, avec leurs montants de l'année active. */
    public function index()
    {
        $annee = AnneeAcademique::where('active', true)->value('id');

        return Promotion::withCount('inscriptions')
            ->with(['frais' => fn ($q) => $q->where('annee_academique_id', $annee)])
            ->orderBy('code')->get();
    }

    /** Crée la promotion avec ses 4 montants, pour l'année active et les années suivantes déjà créées. */
    public function store(Request $r)
    {
        $this->codeEnMajuscules($r);
        $d = $r->validate([
            'code' => ['required', 'string', 'max:10', 'alpha_num:ascii', 'unique:promotions'],
            'nom' => 'nullable|string|max:100',
            ...Frais::regles('required'),
        ], self::MESSAGES);

        $promotion = DB::transaction(function () use ($d) {
            $active = AnneeAcademique::where('active', true)->firstOrFail();
            $promotion = Promotion::create(['code' => $d['code'], 'nom' => $d['nom'] ?? null]);

            foreach (AnneeAcademique::where('libelle', '>=', $active->libelle)->pluck('id') as $annee) {
                foreach ($d['montants'] as $type => $montant) {
                    $promotion->frais()->create(['annee_academique_id' => $annee, 'type' => $type, 'montant' => $montant]);
                }
            }
            Journal::noter('parametres', 'ajout', "Promotion créée : $promotion->code");
            return $promotion;
        });

        return response()->json($promotion->refresh()->load('frais'), 201);
    }

    /** Renomme, désactive ou active une promotion, ou change ses montants de l'année active. */
    public function update(Request $r, Promotion $promotion, PaiementService $service)
    {
        $this->codeEnMajuscules($r);
        $d = $r->validate([
            'code' => ['sometimes', 'required', 'string', 'max:10', 'alpha_num:ascii', Rule::unique('promotions')->ignore($promotion)],
            'nom' => 'sometimes|nullable|string|max:100',
            'active' => 'sometimes|required|boolean',
            ...Frais::regles('sometimes'),
        ], self::MESSAGES);

        DB::transaction(function () use ($d, $promotion, $service) {
            $avant = $promotion->attributesToArray();
            $promotion->update(collect($d)->except('montants')->all());
            $changements = Journal::comparer($avant, $promotion->attributesToArray(),
                ['code' => 'Code', 'nom' => 'Nom', 'active' => 'Active']);
            if ($changements) {
                Journal::noter('parametres', 'modification', "Promotion modifiée : $promotion->code", $changements);
            }
            if (! isset($d['montants'])) {
                return;
            }

            $annee = AnneeAcademique::where('active', true)->firstOrFail();
            $service->fixerMontants($annee->id, $promotion->id, $d['montants']);
        });

        return $promotion;
    }

    /** Suppression définitive : seulement si aucun étudiant n'y a jamais été inscrit. */
    public function destroy(Promotion $promotion)
    {
        DB::transaction(function () use ($promotion) {
            Promotion::lockForUpdate()->findOrFail($promotion->id);
            abort_if($promotion->inscriptions()->exists(), 422,
                'Des étudiants sont inscrits dans cette promotion : désactivez-la au lieu de la supprimer.');
            $promotion->frais()->delete();
            $promotion->delete();
            Journal::noter('parametres', 'suppression', "Promotion supprimée : $promotion->code");
        });

        return response()->noContent();
    }

    private function codeEnMajuscules(Request $r): void
    {
        if (is_string($r->code)) {
            $r->merge(['code' => Str::upper(trim($r->code))]);
        }
    }
}
