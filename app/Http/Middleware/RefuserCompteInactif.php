<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * La connexion refuse déjà un compte désactivé ; ce contrôle ferme aussi les
 * sessions, cookies « se souvenir de moi » et clés d'accès encore valides.
 */
class RefuserCompteInactif
{
    private const MESSAGE = 'Votre compte est désactivé. Contactez votre responsable.';

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User || $user->actif !== false) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => self::MESSAGE], 401);
        }

        return redirect()->route('login', status: 303)->withErrors(['email' => self::MESSAGE]);
    }
}
