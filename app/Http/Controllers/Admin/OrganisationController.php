<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Departement;
use App\Models\SeuilAutorisation;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrganisationController extends Controller
{
    private const TYPES_SITE = ['ferme' => 'Ferme', 'bureau' => 'Bureau'];

    public function index(): Response
    {
        $membres = ['users as membres_count' => fn ($query) => $query->where('actif', true)];
        $seuils = SeuilAutorisation::query()->get();

        return Inertia::render('admin/organisation', [
            'sites' => Site::query()->withCount($membres)->orderBy('code')->get(),
            'typesSite' => self::TYPES_SITE,
            'departements' => Departement::query()->withCount($membres)->orderBy('code')->get(),
            'typesSeuil' => SeuilAutorisation::TYPES,
            'seuils' => collect(SeuilAutorisation::TYPES)->map(fn (string $libelle, string $type): array => [
                'niveau3' => $seuils->where('type_operation', $type)->firstWhere('niveau', 3)?->montant_max,
                'niveau2' => $seuils->where('type_operation', $type)->firstWhere('niveau', 2)?->montant_max,
            ]),
            // Un niveau 3 n'agit que dans son département : sans lui, il ne peut plus rien écrire.
            'chefsSansDepartement' => User::query()->where('actif', true)->where('is_admin', false)
                ->where('niveau_hierarchie', 3)->whereNull('departement_id')->orderBy('name')->pluck('name'),
            'seuilsDefinis' => $seuils->isNotEmpty(),
        ]);
    }

    public function storeSite(Request $request): RedirectResponse
    {
        Site::query()->create($request->validate([
            'code' => ['required', 'string', 'max:12', 'alpha_dash', Rule::unique('sites', 'code')],
            ...$this->reglesSite(),
        ]));

        return back()->with('success', 'Site créé.');
    }

    public function updateSite(Request $request, Site $site): RedirectResponse
    {
        $data = $request->validate($this->reglesSite());
        $this->refuserSiOccupe($site, (bool) $data['actif']);
        $site->update($data);

        return back()->with('success', 'Site modifié.');
    }

    public function storeDepartement(Request $request): RedirectResponse
    {
        Departement::query()->create($request->validate([
            'code' => ['required', 'string', 'max:12', 'alpha_dash', Rule::unique('departements', 'code')],
            ...$this->reglesDepartement(),
        ]));

        return back()->with('success', 'Département créé.');
    }

    /** Le code ne se modifie pas : la matrice des droits et les calendriers s'y réfèrent. */
    public function updateDepartement(Request $request, Departement $departement): RedirectResponse
    {
        $data = $request->validate($this->reglesDepartement());
        $this->refuserSiOccupe($departement, (bool) $data['actif']);
        $departement->update($data);

        return back()->with('success', 'Département modifié.');
    }

    public function updateSeuils(Request $request): RedirectResponse
    {
        $regles = ['valide_par_direction' => ['accepted']];
        foreach (array_keys(SeuilAutorisation::TYPES) as $type) {
            $regles["seuils.{$type}.niveau3"] = ['required', 'numeric', 'min:0', 'max:999999999999'];
            $regles["seuils.{$type}.niveau2"] = ['required', 'numeric', "gte:seuils.{$type}.niveau3", 'max:999999999999'];
        }
        $data = $request->validate($regles, [
            'valide_par_direction.accepted' => 'Confirmez que la Direction a validé cette grille.',
            '*.*.*.gte' => 'Le plafond du niveau 2 doit être au moins égal à celui du niveau 3.',
        ]);

        DB::transaction(function () use ($data): void {
            foreach (SeuilAutorisation::TYPES as $type => $libelle) {
                foreach ([3, 2] as $niveau) {
                    SeuilAutorisation::query()->updateOrCreate(
                        ['niveau' => $niveau, 'type_operation' => $type],
                        ['libelle' => "{$libelle} — niveau {$niveau}", 'montant_max' => $data['seuils'][$type]["niveau{$niveau}"], 'valide_par_direction' => true],
                    );
                }
            }
        });

        return back()->with('success', 'Seuils enregistrés — ils s’appliquent dès la prochaine approbation.');
    }

    /** @return array<string, mixed> */
    private function reglesSite(): array
    {
        return ['nom' => ['required', 'string', 'max:255'], 'type' => ['required', Rule::in(array_keys(self::TYPES_SITE))], 'actif' => ['required', 'boolean']];
    }

    /** @return array<string, mixed> */
    private function reglesDepartement(): array
    {
        return ['nom' => ['required', 'string', 'max:255'], 'actif' => ['required', 'boolean']];
    }

    private function refuserSiOccupe(Site|Departement $entite, bool $actif): void
    {
        if (! $actif && $entite->users()->where('actif', true)->exists()) {
            throw ValidationException::withMessages(['actif' => 'Des membres actifs y sont rattachés. Réaffectez-les avant de désactiver.']);
        }
    }
}
