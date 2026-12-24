<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Carte, Etudiant, Journal};
use App\Services\{CarteService, PaiementService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash, RateLimiter, Storage};

class CarteController extends Controller
{
    private const ESSAIS = 5;
    private const BLOCAGE = 900; // 15 minutes

    /** Première carte, ou remplacement d'une carte perdue. */
    public function store(Etudiant $etudiant, CarteService $service)
    {
        $remplace = $etudiant->cartes()->exists();
        $pin = $service->creer($etudiant);
        Journal::noter('cartes', 'ajout', ($remplace ? 'Carte remplacée : ' : 'Carte créée : ').$etudiant->identite());

        return response()->json(['pin' => $pin], 201);
    }

    /** PIN oublié : la carte reste la même. */
    public function pin(Etudiant $etudiant, CarteService $service)
    {
        abort_unless($etudiant->cartes()->where('active', true)->exists(), 422, "Cet étudiant n'a pas encore de carte.");

        $pin = $service->nouveauPin($etudiant);
        Journal::noter('cartes', 'modification', 'Nouveau PIN : '.$etudiant->identite());

        return ['pin' => $pin];
    }

    public function pdf(Etudiant $etudiant, CarteService $service)
    {
        $pdf = $service->pdf($etudiant);
        Journal::noter('cartes', 'modification', 'PDF de la carte ouvert : '.$etudiant->identite());

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="carte-'.$etudiant->matricule.'.pdf"',
        ]);
    }

    public function photo(Request $r, Etudiant $etudiant)
    {
        $r->validate(['photo' => 'required|image|mimes:jpg|max:2048']);

        $ancienne = $etudiant->photo;
        $etudiant->update(['photo' => $r->file('photo')->store('photos', 'local')]);
        if ($ancienne) {
            Storage::disk('local')->delete($ancienne);
        }
        Journal::noter('cartes', 'modification', 'Photo changée : '.$etudiant->identite());

        return $etudiant;
    }

        public function voirPhoto(Etudiant $etudiant)
    {
        abort_unless($etudiant->photo && Storage::disk('local')->exists($etudiant->photo), 404, 'Aucune photo pour cet étudiant.');

        return Storage::disk('local')->response($etudiant->photo);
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
