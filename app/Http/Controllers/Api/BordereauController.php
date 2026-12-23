<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Paiement;
use App\Services\BordereauService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BordereauController extends Controller
{
    /** Remplit le formulaire à partir de la photo. Rien n'est enregistré : l'agent vérifie, puis valide le paiement. */
    public function lire(Request $r, BordereauService $service)
    {
        $r->validate(['image' => 'required|image|mimes:jpg,png|max:8192']);
        $champs = $service->lire($r->file('image')->getRealPath());

        return [
            'champs' => $champs,
            'deja_utilise' => $champs['numero_bordereau'] !== null
                && Paiement::where('numero_actif', $champs['numero_bordereau'])->exists(),
        ];
    }

    /** Photo du bordereau gardée comme preuve du paiement. */
    public function image(Paiement $paiement)
    {
        /** @var \Illuminate\Filesystem\FilesystemAdapter $disque */
        $disque = Storage::disk('local');
        abort_unless($paiement->image && $disque->exists($paiement->image), 404, 'Aucune image pour ce paiement.');

        return $disque->response($paiement->image);
    }
}
