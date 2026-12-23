<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Inscription extends Model
{
    protected $guarded = [];
    public function annee() { return $this->belongsTo(AnneeAcademique::class, 'annee_academique_id'); }
    public function promotion() { return $this->belongsTo(Promotion::class); }
}
