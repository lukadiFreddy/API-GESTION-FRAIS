<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Un message écrit par quelqu'un, ou une alerte écrite par l'application. */
class Message extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];
    protected $casts = ['alerte' => 'boolean', 'important' => 'boolean', 'lu' => 'boolean'];

    public function lecteurs()
    {
        return $this->belongsToMany(User::class)->withPivot('lu_le', 'supprime_le');
    }

    /** Alerte automatique. La personne qui vient de faire l'opération ne la reçoit pas. */
    public static function alerter(Collection $users, string $titre, string $contenu, ?string $lien = null, bool $important = false): void
    {
        $ids = $users->pluck('id')->diff([request()->user()?->id])->unique();
        if ($ids->isEmpty()) {
            return;
        }
        self::create([
            'auteur' => 'GESTION-FRAIS',
            'alerte' => true,
            'important' => $important,
            'destinataires' => $ids->count() > 1 ? 'Personnes concernées' : $users->firstWhere('id', $ids->first())->name,
            'titre' => $titre,
            'contenu' => $contenu,
            'lien' => $lien,
        ])->lecteurs()->attach($ids);
    }
}
