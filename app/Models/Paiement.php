<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Paiement extends Model
{
    protected $guarded = [];
    public function etudiant() { return $this->belongsTo(Etudiant::class); }
    public function agent() { return $this->belongsTo(User::class, 'user_id'); }
    public function annulateur() { return $this->belongsTo(User::class, 'annule_par'); }
    public function repartitions() { return $this->hasMany(Repartition::class); }
}
