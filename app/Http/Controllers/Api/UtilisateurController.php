<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Paiement, Role, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\Rule;

class UtilisateurController extends Controller
{
    private const MESSAGES = [
        'name.*' => 'Entrez le nom complet.',
        'email.unique' => 'Cet e-mail est déjà utilisé par un autre compte.',
        'email.*' => 'Entrez un e-mail valable.',
        'password.*' => 'Le mot de passe doit avoir au moins 8 caractères.',
        'role_id.*' => 'Choisissez un rôle actif.',
    ];

    /** Les comptes, avec leur rôle et leur dernière activité. */
    public function index()
    {
        return User::with('role')->withMax('tokens as derniere_activite', 'last_used_at')->orderBy('name')->get();
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|max:72',
            'role_id' => ['required', Rule::exists('roles', 'id')->where('actif', true)],
        ], self::MESSAGES);
        $this->verifierRole($r, Role::find($d['role_id']));

        return response()->json(User::create($d)->refresh()->load('role'), 201);
    }

    public function update(Request $r, User $utilisateur)
    {
        $d = $r->validate([
            'name' => 'sometimes|required|string|max:100',
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users')->ignore($utilisateur)],
            'password' => 'sometimes|required|string|min:8|max:72',
            // Un rôle désactivé reste valable pour ceux qui l'ont déjà
            'role_id' => ['sometimes', 'required', Rule::exists('roles', 'id')
                ->where(fn ($q) => $q->where('actif', true)->orWhere('id', $utilisateur->role_id))],
            'actif' => 'sometimes|required|boolean',
        ], self::MESSAGES);

        $this->verifierRole($r, $utilisateur->role);
        if (isset($d['role_id'])) {
            $this->verifierRole($r, Role::find($d['role_id']));
        }
        // Personne ne se bloque lui-même : il reste donc toujours au moins un administrateur actif
        if ($utilisateur->is($r->user())) {
            abort_if((int) ($d['role_id'] ?? $utilisateur->role_id) !== $utilisateur->role_id || ! ($d['actif'] ?? true),
                422, 'Vous ne pouvez pas désactiver votre compte ni changer votre propre rôle.');
        }

        DB::transaction(function () use ($d, $r, $utilisateur) {
            $utilisateur->update($d);
            // Un compte désactivé ou un mot de passe changé ferme les sessions ouvertes, sauf celle en cours
            if (! $utilisateur->actif || isset($d['password'])) {
                $utilisateur->tokens()
                    ->when($utilisateur->is($r->user()), fn ($q) => $q->whereKeyNot($r->user()->currentAccessToken()->getKey()))
                    ->delete();
            }
        });

        return $utilisateur->load('role');
    }

    /** Suppression définitive : seulement si le compte n'a enregistré ni annulé aucun paiement. */
    public function destroy(Request $r, User $utilisateur)
    {
        $this->verifierRole($r, $utilisateur->role);
        abort_if($utilisateur->is($r->user()), 422, 'Vous ne pouvez pas supprimer votre propre compte.');

        DB::transaction(function () use ($utilisateur) {
            User::lockForUpdate()->findOrFail($utilisateur->id);
            abort_if(Paiement::where('user_id', $utilisateur->id)->orWhere('annule_par', $utilisateur->id)->exists(), 422,
                'Ce compte a enregistré des paiements : désactivez-le au lieu de le supprimer.');
            $utilisateur->tokens()->delete();
            $utilisateur->delete();
        });
        if ($utilisateur->photo) {
            Storage::disk('local')->delete($utilisateur->photo);
        }

        return response()->noContent();
    }

    /** Téléphone perdu par un collègue : il configurera un nouveau code à sa prochaine entrée dans Paramètres. */
    public function reinitialiserOtp(Request $r, User $utilisateur)
    {
        $this->verifierRole($r, $utilisateur->role);
        abort_if($utilisateur->is($r->user()), 422, 'Pour votre compte, utilisez « Changer de téléphone ».');
        $utilisateur->oublierTelephone();

        return response()->noContent();
    }

    private function verifierRole(Request $r, Role $role): void
    {
        abort_unless($r->user()->domine($role), 403, 'Ce rôle a plus de droits que le vôtre.');
    }
}
