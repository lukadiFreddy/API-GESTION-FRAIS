<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Frais extends Model
{
    public const TYPES = ['inscription', 'reinscription', 'tranche1', 'tranche2'];

    protected $guarded = [];
    protected $table = 'frais';

    /** Les 4 montants d'une promotion vont toujours ensemble. */
    public static function regles(string $presence): array
    {
        $regles = ['montants' => [$presence, 'array:'.implode(',', self::TYPES)]];
        foreach (self::TYPES as $type) {
            $regles["montants.$type"] = 'required_with:montants|numeric|min:0.01|max:99999999';
        }
        return $regles;
    }
}
