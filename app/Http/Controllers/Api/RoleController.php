<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Journal, Role};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoleController extends Controller
{
    /** Les rôles, du plus simple au plus fort, et la liste des permissions possibles. */
    public function index()
    {
        return [
            'roles' => Role::withCount('utilisateurs')->get()
                ->sortBy([fn ($a, $b) => count($a->permissions) <=> count($b->permissions)])->values(),
            'permissions' => collect(Role::PERMISSIONS)->map(fn ($liste, $module) => [
                'module' => $module,
                'permissions' => collect($liste)->map(fn ($titre, $cle) => ['cle' => $cle, 'titre' => $titre])->values(),
            ])->values(),
        ];
    }

    public function store(Request $r)
    {
        $role = new Role($this->valider($r));
        $this->verifier($r, $role);
        DB::transaction(function () use ($role) {
            $role->save();
            Journal::noter('comptes', 'ajout', "Rôle créé : $role->nom", Journal::comparer([], $this->lisible($role), ['permissions' => 'Permissions']));
        });

        return response()->json($role->refresh(), 201);
    }

    public function update(Request $r, Role $role)
    {
        abort_if($role->acces_total, 422, 'Le rôle Administrateur a toujours toutes les permissions : il ne se modifie pas.');
        $this->verifier($r, $role);
        $avant = $this->lisible($role);
        $role->fill($this->valider($r, $role));
        $this->verifier($r, $role);
        DB::transaction(function () use ($avant, $role) {
            $role->save();
            $changements = Journal::comparer($avant, $this->lisible($role),
                ['nom' => 'Nom', 'description' => 'Description', 'permissions' => 'Permissions', 'actif' => 'Actif']);
            if ($changements) {
                Journal::noter('comptes', 'modification', "Rôle modifié : $role->nom", $changements);
            }
        });

        return $role;
    }

    public function destroy(Request $r, Role $role)
    {
        abort_if($role->acces_total, 422, 'Le rôle Administrateur ne peut pas être supprimé.');
        $this->verifier($r, $role);
        DB::transaction(function () use ($role) {
            Role::lockForUpdate()->findOrFail($role->id);
            abort_if($role->utilisateurs()->exists(), 422, 'Des comptes ont ce rôle : donnez-leur d’abord un autre rôle.');
            $role->delete();
            Journal::noter('comptes', 'suppression', "Rôle supprimé : $role->nom");
        });

        return response()->noContent();
    }

    /** Le rôle avec le titre de ses permissions, pour l'historique. */
    private function lisible(Role $role): array
    {
        $titres = array_merge(...array_values(Role::PERMISSIONS));

        return ['nom' => $role->nom, 'description' => $role->description, 'actif' => $role->actif ?? true,
            'permissions' => array_values(array_intersect_key($titres, array_flip($role->permissions)))];
    }

    private function verifier(Request $r, Role $role): void
    {
        abort_unless($r->user()->domine($role), 403, 'Ce rôle a plus de droits que le vôtre.');
    }

    private function valider(Request $r, ?Role $role = null): array
    {
        $presence = $role ? 'sometimes' : 'bail';
        $d = $r->validate([
            'nom' => [$presence, 'required', 'string', 'max:50', Rule::unique('roles')->ignore($role)],
            'description' => 'sometimes|nullable|string|max:255',
            'permissions' => [$presence, 'required', 'array', 'min:1'],
            'permissions.*' => [Rule::in(Role::toutes())],
            'actif' => 'sometimes|required|boolean',
        ], [
            'nom.unique' => 'Ce rôle existe déjà.',
            'nom.*' => 'Entrez un nom de rôle de 50 caractères au maximum.',
            'permissions.*' => 'Cochez au moins une permission.',
        ]);
        if (isset($d['permissions'])) {
            $d['permissions'] = Role::completer($d['permissions']);
        }

        return $d;
    }
}
