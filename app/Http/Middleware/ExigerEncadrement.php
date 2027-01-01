<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve une écriture aux chefs d'équipe et au-dessus (niveaux 1 à 3) ou aux
 * administrateurs, comme le font déjà les modules Maintenance et Travaux.
 */
class ExigerEncadrement
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->peutEncadrer(), 403, "Cette action est réservée à l'encadrement.");

        return $next($request);
    }
}
