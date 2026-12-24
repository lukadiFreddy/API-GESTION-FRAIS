<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historique global : une ligne par opération. L'application n'a aucune route pour modifier ou effacer une ligne. */
class Journal extends Model
{
    public const UPDATED_AT = null;
    public const MODULES = ['etudiants', 'paiements', 'cartes', 'parametres', 'comptes', 'messages', 'connexions'];
    public const ACTIONS = ['ajout', 'modification', 'suppression', 'annulation', 'verification', 'connexion'];

    protected $table = 'journal';
    protected $guarded = [];
    protected $casts = ['changements' => 'array'];

    /** Le nom de l'auteur est copié : il reste lisible même si son compte est supprimé. */
    public static function noter(string $module, string $action, string $description, array $changements = [], ?User $auteur = null): void
    {
        $auteur ??= request()->user();
        self::create([
            'user_id' => $auteur?->id,
            'auteur' => $auteur?->name ?? 'Système',
            'module' => $module,
            'action' => $action,
            'description' => mb_strimwidth($description, 0, 500, '…'),
            'changements' => $changements ?: null,
            'ip' => request()->ip(),
        ]);
    }

    /** Ce qui a changé, champ par champ. $titres : ['nom' => 'Nom', …], les autres champs sont ignorés. */
    public static function comparer(array $avant, array $apres, array $titres): array
    {
        $changements = [];
        foreach ($titres as $champ => $titre) {
            $a = self::lisible($avant[$champ] ?? null);
            $b = self::lisible($apres[$champ] ?? null);
            if ($a !== $b) {
                $changements[] = ['champ' => $titre, 'avant' => $a, 'apres' => $b];
            }
        }

        return $changements;
    }

    private static function lisible(mixed $valeur): string
    {
        return match (true) {
            is_bool($valeur) => $valeur ? 'Oui' : 'Non',
            is_array($valeur) => implode(', ', $valeur),
            is_float($valeur) => self::dollars($valeur),
            default => (string) $valeur,
        };
    }

    /** 1250.5 devient « 1 250,50 $ », 340 devient « 340 $ ». */
    public static function dollars(float|string $montant): string
    {
        return number_format((float) $montant, fmod((float) $montant, 1) ? 2 : 0, ',', ' ').' $';
    }
}
