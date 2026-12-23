<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Carte, Etudiant};
use App\Services\{CarteService, PaiementService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash, RateLimiter};

class CarteController extends Controller
{
    private const ESSAIS = 5;
    private const BLOCAGE = 900; // 15 minutes

    /** Première carte, ou remplacement d'une carte perdue. */
    public function store(Etudiant $etudiant, CarteService $service)
    {
        return response()->json(['pin' => $service->creer($etudiant)], 201);
    }

    /** PIN oublié : la carte reste la même. */
    public function pin(Etudiant $etudiant, CarteService $service)
    {
        abort_unless($etudiant->cartes()->where('active', true)->exists(), 422, "Cet étudiant n'a pas encore de carte.");

        return ['pin' => $service->nouveauPin($etudiant)];
    }

    /** Page ouverte par le QR code : l'étudiant donne son PIN et consulte, sans rien modifier. */
    public function consulter(Request $r, string $jeton, PaiementService $service)
    {
        $d = $r->validate(['pin' => 'required|digits:6']);
        $carte = Carte::with('etudiant')->where('jeton', $jeton)->where('active', true)->first();
        abort_if(! $carte, 404, 'Carte inconnue ou désactivée.');

        // L'essai est compté avant la vérification, pour que des envois simultanés ne contournent pas la limite
        $cle = 'pin-carte:'.$carte->id;
        abort_if(RateLimiter::hit($cle, self::BLOCAGE) > self::ESSAIS, 429,
            'Trop d’essais. Réessayez dans 15 minutes.');

        $etudiant = $carte->etudiant;
        abort_unless($etudiant->pin && Hash::check($d['pin'], $etudiant->pin), 401, 'PIN incorrect.');
        RateLimiter::clear($cle);

        return [
            'etudiant' => $etudiant->only('matricule', 'nom', 'postnom', 'prenom', 'sexe'),
            'solde' => $service->solde($etudiant),
            'paiements' => $etudiant->paiements()->whereNull('annule_le')->orderBy('date_operation')->orderBy('id')
                ->get(['numero_bordereau', 'montant', 'date_operation']),
        ];
    }
}
