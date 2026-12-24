<?php
namespace App\Models;

use App\Http\Middleware\Otp;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role_id', 'actif'];
    protected $hidden = ['password', 'remember_token', 'otp_secret', 'otp_dernier'];
    protected $casts = ['password' => 'hashed', 'actif' => 'boolean', 'otp_secret' => 'encrypted', 'otp_actif' => 'boolean'];

    public function role() { return $this->belongsTo(Role::class); }

    /** Vrai si le rôle a au moins une de ces permissions. */
    public function peut(string ...$permissions): bool
    {
        return (bool) array_intersect($permissions, $this->role->permissions);
    }

    /** Les comptes actifs dont le rôle a au moins une de ces permissions. */
    public static function quiPeuvent(string ...$permissions): Collection
    {
        return self::with('role')->where('actif', true)->get()->filter->peut(...$permissions);
    }

    /** Téléphone perdu ou changé : le code OTP sera à configurer de nouveau. */
    public function oublierTelephone(): void
    {
        $this->forceFill(['otp_secret' => null, 'otp_actif' => false, 'otp_dernier' => 0])->save();
        Otp::fermer(...$this->tokens()->pluck('id'));
    }

    /** On ne touche pas à un rôle plus fort que le sien : personne ne peut se donner plus de droits. */
    public function domine(Role $role): bool
    {
        return $this->role->acces_total
            || (! $role->acces_total && ! array_diff($role->permissions, $this->role->permissions));
    }
}
