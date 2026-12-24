<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required']);
        $user = User::where('email', $d['email'])->first();
        abort_unless($user && Hash::check($d['password'], $user->password), 401, 'Identifiants incorrects.');
        abort_unless($user->actif, 403, 'Ce compte est désactivé.');

        return ['token' => $user->createToken('web')->plainTextToken, 'user' => $user->load('role')];
    }

    public function logout(Request $r)
    {
        $r->user()->currentAccessToken()->delete();
        return response()->noContent();
    }
}
