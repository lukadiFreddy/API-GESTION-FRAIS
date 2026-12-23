<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role', 'actif'];
    protected $hidden = ['password', 'remember_token', 'otp_secret', 'otp_dernier'];
    protected $casts = ['password' => 'hashed', 'actif' => 'boolean', 'otp_secret' => 'encrypted', 'otp_actif' => 'boolean'];
}
