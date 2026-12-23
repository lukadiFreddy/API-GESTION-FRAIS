<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{AnneeAcademique, Promotion};
use App\Services\PaiementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    private const TYPES = ['inscription', 'reinscription', 'tranche1', 'tranche2'];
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
            ...$this->reglesMontants('required'),
        ], self::MESSAGES);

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

    /** Renomme, retire (active = false), remet une promotion ou change ses montants de l'année active. */
    public function update(Request $r, Promotion $promotion, PaiementService $service)
    {
        $this->codeEnMajuscules($r);
        $d = $r->validate([
            'code' => ['sometimes', 'required', 'string', 'max:10', 'alpha_num:ascii', Rule::unique('promotions')->ignore($promotion)],
            'nom' => 'sometimes|nullable|string|max:100',
            'active' => 'sometimes|required|boolean',
            ...$this->reglesMontants('sometimes'),
        ], self::MESSAGES);

        DB::transaction(function () use ($d, $promotion, $service) {
            $promotion->update(collect($d)->except('montants')->all());
            if (! isset($d['montants'])) {
                return;
            }

            $annee = AnneeAcademique::where('active', true)->firstOrFail();
            foreach ($d['montants'] as $type => $montant) {
                $promotion->frais()->updateOrCreate(
                    ['annee_academique_id' => $annee->id, 'type' => $type], ['montant' => $montant]);
            }
            $service->recalculerPromotion($annee->id, $promotion->id);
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
        });

        return response()->noContent();
    }

    /** Les 4 montants vont toujours ensemble. */
    private function reglesMontants(string $presence): array
    {
        $regles = ['montants' => [$presence, 'array:'.implode(',', self::TYPES)]];
        foreach (self::TYPES as $type) {
            $regles["montants.$type"] = 'required_with:montants|numeric|min:0.01|max:99999999';
        }
        return $regles;
    }

    private function codeEnMajuscules(Request $r): void
    {
        if (is_string($r->code)) {
            $r->merge(['code' => Str::upper(trim($r->code))]);
        }
    }
}
