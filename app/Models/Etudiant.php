<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Etudiant extends Model
{
    protected $guarded = [];
    protected $hidden = ['pin'];

    /** « Lukadi Tshitenge Freddy (ISIPA-2026-00001) », pour l'historique. */
    public function identite(): string
    {
        return implode(' ', array_filter([$this->nom, $this->postnom, $this->prenom]))." ($this->matricule)";
    }

    public function inscriptions() { return $this->hasMany(Inscription::class); }
    public function cartes() { return $this->hasMany(Carte::class); }
    public function paiements() { return $this->hasMany(Paiement::class); }
}
