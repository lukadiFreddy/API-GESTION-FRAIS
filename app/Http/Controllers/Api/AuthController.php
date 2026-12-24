<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\{Journal, User};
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
        }
        abort_unless($correct, 401, 'Identifiants incorrects.');
        abort_unless($user->actif, 403, 'Ce compte est désactivé.');
        Journal::noter('connexions', 'connexion', 'Connexion', [], $user);

        return ['token' => $user->createToken('web')->plainTextToken, 'user' => $user->load('role')];
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();
        Journal::noter('connexions', 'connexion', 'Déconnexion');
        return response()->noContent();
    }
}
