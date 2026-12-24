<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Journal, Message, User};
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required']);
        $user = User::where('email', $d['email'])->first();
        $correct = $user && Hash::check($d['password'], $user->password);
        if ($user && (! $correct || ! $user->actif)) {
            Journal::noter('connexions', 'connexion',
                'Connexion refusée : '.($correct ? 'compte désactivé' : 'mot de passe incorrect'), [], $user);
            if (! $correct) {
                $this->surveiller($user);
            }
        }
        abort_unless($correct, 401, 'Identifiants incorrects.');
        abort_unless($user->actif, 403, 'Ce compte est désactivé.');
        Journal::noter('connexions', 'connexion', 'Connexion', [], $user);

        return ['token' => $user->createToken('web')->plainTextToken, 'user' => $user->load('role')];
    }

    /** Au 3e mot de passe incorrect en 15 minutes, on prévient la personne et ceux qui gèrent les comptes. */
    private function surveiller(User $user): void
    {
        $refus = Journal::where('user_id', $user->id)->where('created_at', '>=', now()->subMinutes(15))
            ->where('description', 'like', 'Connexion refusée : mot de passe%')->count();
        if ($refus === 3) {
            Message::alerter(User::quiPeuvent('utilisateurs.gerer')->push($user), "3 connexions refusées : $user->name",
                "3 mots de passe incorrects en moins de 15 minutes pour le compte « $user->name ». Si ce n’était pas cette personne, il faut changer le mot de passe.", null, true);
        }
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();
        Journal::noter('connexions', 'connexion', 'Déconnexion');
        return response()->noContent();
    }
}
