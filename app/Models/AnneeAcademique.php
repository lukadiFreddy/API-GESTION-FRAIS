<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnneeAcademique extends Model
{
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
    protected $table = 'annees_academiques';
    public function inscriptions() { return $this->hasMany(Inscription::class); }
}
