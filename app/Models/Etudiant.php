<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Etudiant extends Model
{
    protected $guarded = [];
    protected $hidden = ['pin'];

    public function inscriptions() { return $this->hasMany(Inscription::class); }
    public function paiements() { return $this->hasMany(Paiement::class); }
}
