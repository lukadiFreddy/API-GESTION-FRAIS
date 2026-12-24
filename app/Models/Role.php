<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    /** Tout ce qu'un rôle peut permettre, rangé par module. Une ligne ajoutée ici apparaît dans la page Rôles. */
    public const PERMISSIONS = [
        'Étudiants' => [
            'etudiants.voir' => 'Voir les étudiants, leurs fiches et leurs soldes',
            'etudiants.gerer' => 'Inscrire, réinscrire et modifier un étudiant',
        ],
        'Paiements' => [
            'paiements.voir' => 'Voir l’historique et les montants reçus',
            'paiements.enregistrer' => 'Enregistrer un paiement et scanner un bordereau',
            'paiements.annuler' => 'Annuler un paiement',
            'paiements.verifier' => 'Vérifier les paiements avec le relevé de la banque',
        ],
        'Cartes' => [
            'cartes.voir' => 'Voir la situation des cartes',
            'cartes.delivrer' => 'Délivrer une carte, changer le PIN et la photo',
        ],
        'Messages' => [
            'messages.diffuser' => 'Écrire à un rôle ou à toute l’équipe',
        ],
        'Historique' => [
            'historique.voir' => 'Voir toutes les opérations faites dans l’application',
        ],
        'Paramètres' => [
            'parametres.gerer' => 'Gérer les années, les promotions et les montants',
            'utilisateurs.gerer' => 'Gérer les comptes, les rôles et les permissions',
        ],
    ];

    protected $guarded = [];
    protected $casts = ['actif' => 'boolean', 'acces_total' => 'boolean'];

    public function utilisateurs() { return $this->hasMany(User::class); }

    public static function toutes(): array
    {
        return array_keys(array_merge(...array_values(self::PERMISSIONS)));
    }

    /** Agir dans un module oblige à le voir : « gérer » ajoute « voir ». */
    public static function completer(array $permissions): array
    {
        foreach ($permissions as $permission) {
            $permissions[] = strtok($permission, '.').'.voir';
        }

        return array_values(array_intersect(self::toutes(), $permissions));
    }

    /** Le rôle Administrateur a toujours toutes les permissions, même celles ajoutées plus tard. */
    protected function permissions(): Attribute
    {
        return Attribute::make(
            get: fn ($valeur, $a) => ($a['acces_total'] ?? false) ? self::toutes() : json_decode($valeur ?? '[]', true),
            set: fn ($valeur) => json_encode($valeur),
        );
    }
}
