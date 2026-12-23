<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $guarded = [];
    protected $casts = ['active' => 'boolean'];
    public function inscriptions() { return $this->hasMany(Inscription::class); }
    public function frais() { return $this->hasMany(Frais::class); }
}
