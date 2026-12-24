<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Laisse passer si le rôle a au moins une des permissions : Permission::class.':etudiants.voir,cartes.delivrer' */
class Permission
{
    public function handle(Request $request, Closure $next, string ...$permissions)
    {
        abort_unless($request->user()->peut(...$permissions), 403, 'Votre rôle ne permet pas cette opération.');

        return $next($request);
    }
}
