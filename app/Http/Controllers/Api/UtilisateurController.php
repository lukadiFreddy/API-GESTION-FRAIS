<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UtilisateurController extends Controller
{
    public function index()
    {
        return User::orderBy('name')->get();
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:72',
            'role' => 'required|in:admin,agent',
        ]);

        return response()->json(User::create($d)->refresh(), 201);
    }

    public function update(Request $r, User $utilisateur)
    {
        $d = $r->validate([
            'name' => 'sometimes|required|string|max:100',
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($utilisateur)],
            'password' => 'sometimes|required|string|min:8|max:72',
            'role' => 'sometimes|required|in:admin,agent',
            'actif' => 'sometimes|required|boolean',
        ]);

        // Un admin ne peut pas se bloquer lui-même : il reste donc toujours au moins un admin actif
        if ($utilisateur->is($r->user())) {
            abort_if(($d['role'] ?? 'admin') !== 'admin' || ! ($d['actif'] ?? true), 422,
                'Vous ne pouvez pas désactiver votre compte ni retirer votre rôle admin.');
        }

        DB::transaction(function () use ($d, $r, $utilisateur) {
            $utilisateur->update($d);
            // Un compte désactivé ou un mot de passe changé ferme les sessions ouvertes, sauf celle de l'admin en cours
            if (! $utilisateur->actif || isset($d['password'])) {
                $utilisateur->tokens()
                    ->when($utilisateur->is($r->user()), fn ($q) => $q->whereKeyNot($r->user()->currentAccessToken()->getKey()))
                    ->delete();
            }
        });

        return $utilisateur;
    }
}
