<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Promotion};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    private const TYPES = ['inscription', 'reinscription', 'tranche1', 'tranche2'];

    public function index()
    {
        return Promotion::withCount('inscriptions')->orderBy('code')->get();
    }

    /** Crée la promotion avec ses 4 montants, pour l'année active et les années suivantes déjà créées. */
    public function store(Request $r)
    {
        $this->codeEnMajuscules($r);
        $d = $r->validate([
            'code' => ['required', 'string', 'max:10', 'alpha_num:ascii', 'unique:promotions'],
            'nom' => 'nullable|string|max:100',
            'montants' => ['required', 'array:'.implode(',', self::TYPES)],
            ...array_fill_keys(array_map(fn ($t) => "montants.$t", self::TYPES), 'required|numeric|min:0.01|max:99999999'),
        ], ['code.unique' => 'Cette promotion existe déjà.']);

        $promotion = DB::transaction(function () use ($d) {
            $active = AnneeAcademique::where('active', true)->firstOrFail();
            $promotion = Promotion::create(['code' => $d['code'], 'nom' => $d['nom'] ?? null]);

            foreach (AnneeAcademique::where('libelle', '>=', $active->libelle)->pluck('id') as $annee) {
                foreach ($d['montants'] as $type => $montant) {
                    $promotion->frais()->create(['annee_academique_id' => $annee, 'type' => $type, 'montant' => $montant]);
                }
            }
            return $promotion;
        });

        return response()->json($promotion->refresh()->load('frais'), 201);
    }

    /** Renomme, retire (active = false) ou remet une promotion. */
    public function update(Request $r, Promotion $promotion)
    {
        $this->codeEnMajuscules($r);
        $promotion->update($r->validate([
            'code' => ['sometimes', 'required', 'string', 'max:10', 'alpha_num:ascii', Rule::unique('promotions')->ignore($promotion)],
            'nom' => 'sometimes|nullable|string|max:100',
            'active' => 'sometimes|required|boolean',
        ], ['code.unique' => 'Cette promotion existe déjà.']));

        return $promotion;
    }

    /** Suppression définitive : seulement si aucun étudiant n'y a jamais été inscrit. */
    public function destroy(Promotion $promotion)
    {
        DB::transaction(function () use ($promotion) {
            Promotion::lockForUpdate()->findOrFail($promotion->id);
            abort_if($promotion->inscriptions()->exists(), 422,
                'Des étudiants sont inscrits dans cette promotion : retirez-la au lieu de la supprimer.');
            $promotion->frais()->delete();
            $promotion->delete();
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
