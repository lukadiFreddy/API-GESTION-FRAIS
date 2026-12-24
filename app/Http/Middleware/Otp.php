<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Paramètres : il faut avoir entré le code du téléphone. L'accès se referme après 15 minutes sans activité. */
class Otp
{
    private static function cle(Request $request): string
    {
        return 'otp-ouvert:'.$request->user()->currentAccessToken()->getKey();
    }

    /** Referme Paramètres pour ces sessions, sans attendre les 15 minutes. */
    public static function fermer(int ...$sessions): void
    {
        foreach ($sessions as $id) {
            Cache::forget("otp-ouvert:$id");
        }
    }

    public static function ouvrir(Request $request): void
    {
        Cache::put(self::cle($request), true, now()->addMinutes(15));
    }

    public static function ouvert(Request $request): bool
    {
        return Cache::has(self::cle($request));
    }

    public function handle(Request $request, Closure $next)
    {
        abort_unless(self::ouvert($request), 423, 'Entrez le code de votre téléphone pour continuer.');
        self::ouvrir($request);

        return $next($request);
    }
}
