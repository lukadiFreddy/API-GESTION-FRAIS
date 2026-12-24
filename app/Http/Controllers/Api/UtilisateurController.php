<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Journal, Message, Paiement, Role, User};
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

        $utilisateur = DB::transaction(function () use ($d) {
            $utilisateur = User::create($d)->refresh()->load('role');
            Journal::noter('comptes', 'ajout', "Compte créé : {$this->resume($utilisateur)}");

            return $utilisateur;
        });

        return response()->json($utilisateur, 201);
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
            $avant = $this->lisible($utilisateur);
            $utilisateur->update($d);
            $utilisateur->load('role');
            $changements = Journal::comparer($avant, $this->lisible($utilisateur),
                ['name' => 'Nom', 'email' => 'E-mail', 'role' => 'Rôle', 'actif' => 'Actif']);
            if (isset($d['password'])) {
                $changements[] = ['champ' => 'Mot de passe', 'avant' => '', 'apres' => 'Changé'];
            }
            if ($changements) {
                Journal::noter('comptes', 'modification', "Compte modifié : {$this->resume($utilisateur)}", $changements);
            }
            if ($avant['role'] !== $utilisateur->role->nom) {
                Message::alerter(collect([$utilisateur]), 'Votre rôle a changé',
                    "{$r->user()->name} vous a donné le rôle {$utilisateur->role->nom}. Votre menu suit ce nouveau rôle.");
            }
            if (isset($d['password'])) {
                Message::alerter(collect([$utilisateur]), 'Votre mot de passe a été changé',
                    "{$r->user()->name} a changé votre mot de passe. Choisissez-en un nouveau dans Mon profil.", '/profil', true);
            }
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
            Journal::noter('comptes', 'suppression', "Compte supprimé : {$this->resume($utilisateur)}");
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
        Journal::noter('comptes', 'modification', "Code OTP réinitialisé : {$this->resume($utilisateur)}");
        Message::alerter(collect([$utilisateur]), 'Votre code OTP est réinitialisé',
            "{$r->user()->name} a réinitialisé votre code. Vous configurerez votre téléphone à la prochaine ouverture de Paramètres.", null, true);

        return response()->noContent();
    }

    private function resume(User $utilisateur): string
    {
        return "$utilisateur->name ($utilisateur->email), {$utilisateur->role->nom}";
    }

    private function lisible(User $utilisateur): array
    {
        return ['role' => $utilisateur->role->nom] + $utilisateur->only('name', 'email', 'actif');
    }

    private function verifierRole(Request $r, Role $role): void
    {
        abort_unless($r->user()->domine($role), 403, 'Ce rôle a plus de droits que le vôtre.');
    }
}
