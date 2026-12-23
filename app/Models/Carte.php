<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Carte extends Model
{
    protected $guarded = [];
    protected $hidden = ['jeton'];
    protected $casts = ['active' => 'boolean'];

    public function etudiant() { return $this->belongsTo(Etudiant::class); }
}
