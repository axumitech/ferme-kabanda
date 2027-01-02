<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\DroitsService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * `droit:ventes` ou `droit:a,b` (l'un des deux suffit). Le site de la fiche
 * ouverte et celui saisi dans le formulaire doivent tous deux être permis :
 * on ne déplace pas une fiche vers un site où l'on n'agit pas.
 */
class ExigerDroit
{
    public function __construct(private DroitsService $droits) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next, string ...$droits): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $sites = $this->sitesDesFiches($request);
        $saisi = ! $request->isMethodSafe() && is_numeric($request->input('site_id')) ? (int) $request->input('site_id') : null;
        foreach ($droits as $droit) {
            $permis = array_filter($sites, fn (?int $site): bool => $this->droits->peut($user, $droit, $site));
            if (count($permis) === count($sites)) {
                if (! $this->droits->peut($user, $droit, $saisi)) {
                    throw ValidationException::withMessages(['site_id' => 'Vous n’agissez que sur votre site d’affectation.']);
                }

                return $next($request);
            }
        }

        abort(403, "Votre niveau, votre département ou votre site ne permet pas cette action. Un administrateur peut l'ajuster dans Membres.");
    }

    /** @return non-empty-list<int|null> */
    private function sitesDesFiches(Request $request): array
    {
        $sites = [null];
        foreach ($request->route()?->parameters() ?? [] as $parametre) {
            $site = $parametre instanceof Model ? ($parametre->getAttributes()['site_id'] ?? null) : null;
            if ($site !== null) {
                $sites[] = (int) $site;
            }
        }

        return $sites;
    }
}
