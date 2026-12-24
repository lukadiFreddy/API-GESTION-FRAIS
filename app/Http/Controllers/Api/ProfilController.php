<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;

/** Chacun gère son propre compte : nom, e-mail, mot de passe et photo. */
class ProfilController extends Controller
{
    /** Mon compte et mes permissions actuelles. */
    public function show(Request $r)
    {
        return $r->user()->load('role');
    }

    public function update(Request $r)
    {
        $user = $r->user();
        $d = $r->validate([
            'name' => 'required|string|max:100',
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
        ], [
            'name.required' => 'Entrez votre nom.',
            'email.unique' => 'Cet e-mail est déjà utilisé par un autre compte.',
            'email.*' => 'Entrez un e-mail valable.',
        ]);

        // L'e-mail sert à se connecter : on vérifie que c'est bien le propriétaire du compte
        if ($d['email'] !== $user->email) {
            $r->validate(['password' => 'required|current_password:sanctum'],
                ['password.*' => 'Pour changer l’e-mail, entrez votre mot de passe actuel.']);
        }
        $avant = $user->only('name', 'email');
        $user->update($d);
        $changements = Journal::comparer($avant, $user->only('name', 'email'), ['name' => 'Nom', 'email' => 'E-mail']);
        if ($changements) {
            Journal::noter('comptes', 'modification', 'Profil modifié par son propriétaire', $changements);
        }

        return $user->load('role');
    }

    public function motDePasse(Request $r)
    {
        $d = $r->validate([
            'actuel' => 'required|current_password:sanctum',
            'password' => 'required|string|min:8|max:72|confirmed|different:actuel',
        ], [
            'actuel.*' => 'Le mot de passe actuel est incorrect.',
            'password.confirmed' => 'Les deux nouveaux mots de passe ne sont pas identiques.',
            'password.different' => 'Le nouveau mot de passe doit être différent de l’ancien.',
            'password.*' => 'Le nouveau mot de passe doit avoir au moins 8 caractères.',
        ]);

        // Les autres appareils sont déconnectés, celui-ci reste ouvert
        DB::transaction(function () use ($d, $r) {
            $r->user()->update(['password' => $d['password']]);
            Journal::noter('comptes', 'modification', 'Mot de passe changé par son propriétaire');
            $r->user()->tokens()->whereKeyNot($r->user()->currentAccessToken()->getKey())->delete();
        });

        return response()->noContent();
    }

    public function photo(Request $r)
    {
        $r->validate(['photo' => 'required|image|mimes:jpg|max:2048'],
            ['photo.*' => 'Choisissez une photo JPG de 2 Mo au maximum.']);

        $user = $r->user();
        $ancienne = $user->photo;
        $user->forceFill(['photo' => $r->file('photo')->store('comptes', 'local')])->save();
        if ($ancienne) {
            Storage::disk('local')->delete($ancienne);
        }
        Journal::noter('comptes', 'modification', 'Photo du profil changée');

        return $user->load('role');
    }

    public function voirPhoto(Request $r)
    {
        $photo = $r->user()->photo;
        abort_unless($photo && Storage::disk('local')->exists($photo), 404, 'Aucune photo.');

        return Storage::disk('local')->response($photo);
    }
}
