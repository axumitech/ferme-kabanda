<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Models\AnimalPlan;
use App\Services\AnimalCalendarService;
use App\Services\LifecycleCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnimalPlanController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('animal-plans/index', [
            'plans' => AnimalPlan::query()->withCount(['animaux as animaux_count' => fn ($query) => $query->where('statut', 'present')])->orderBy('espece')->orderBy('nom')->get(),
            'especes' => AnimalPlan::ESPECES, 'canEdit' => (bool) $request->user()?->is_admin,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorizeAdmin($request);

        return Inertia::render('animal-plans/form', ['plan' => null, 'especes' => AnimalPlan::ESPECES]);
    }

    public function edit(Request $request, AnimalPlan $animalPlan): Response
    {
        $this->authorizeAdmin($request);

        return Inertia::render('animal-plans/form', ['plan' => $animalPlan, 'especes' => AnimalPlan::ESPECES]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $plan = AnimalPlan::query()->create($this->metadata($request));

        return redirect()->route('animal-plans.calendar', $plan)->with('success', 'Plan créé en brouillon. Complétez le calendrier avant validation.');
    }

    public function updateMetadata(Request $request, AnimalPlan $animalPlan): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $this->metadata($request, $animalPlan);
        $request->validate(['version' => ['required', 'integer', 'min:0']]);
        DB::transaction(function () use ($animalPlan, $request, $data): void {
            $plan = AnimalPlan::query()->lockForUpdate()->findOrFail($animalPlan->id);
            $this->assertVersion($plan, $request->integer('version'));
            if ($data['espece'] !== $plan->espece && $plan->animaux()->exists()) {
                throw ValidationException::withMessages(['espece' => 'Un plan déjà rattaché à des animaux ne peut pas changer d’espèce. Créez un nouveau plan.']);
            }
            $plan->update(array_merge($data, ['calendrier_version' => $plan->calendrier_version + 1, 'calendrier_valide_le' => null, 'calendrier_valide_par_id' => null]));
        });

        return redirect()->route('animal-plans.calendar', $animalPlan)->with('success', 'Fiche modifiée. Le plan doit être validé à nouveau avant génération.');
    }

    public function show(Request $request, AnimalPlan $animalPlan): Response
    {
        return Inertia::render('animal-plans/calendar', [
            'plan' => $animalPlan, 'canEdit' => (bool) $request->user()?->is_admin,
            'importDraft' => $request->session()->pull('animal_calendar_import_'.$animalPlan->id),
            'animalsCount' => $animalPlan->animaux()->where('statut', 'present')->count(),
        ]);
    }

    public function update(Request $request, AnimalPlan $animalPlan, LifecycleCalendarService $calendar): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'], 'duree' => ['required', 'integer', 'min:1', 'max:3650'],
            'note' => ['nullable', 'string', 'max:5000'], 'lignes' => ['required', 'array', 'min:1', 'max:200'],
        ]);
        $lines = $calendar->validateLines($data['lignes'], (int) $data['duree']);
        DB::transaction(function () use ($animalPlan, $data, $lines): void {
            $plan = AnimalPlan::query()->lockForUpdate()->findOrFail($animalPlan->id);
            $this->assertVersion($plan, (int) $data['version']);
            $plan->update([
                'calendrier' => $lines, 'calendrier_jours' => $data['duree'], 'calendrier_note' => $data['note'] ?? null,
                'calendrier_version' => $plan->calendrier_version + 1, 'calendrier_valide_le' => null, 'calendrier_valide_par_id' => null,
            ]);
        });

        return back()->with('success', 'Plan enregistré en brouillon. Validez-le pour activer la génération. Les tâches déjà créées sont conservées.');
    }

    public function validatePlan(Request $request, AnimalPlan $animalPlan, LifecycleCalendarService $calendar, AnimalCalendarService $generator): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($animalPlan, $request, $data, $calendar): void {
            $plan = AnimalPlan::query()->lockForUpdate()->findOrFail($animalPlan->id);
            $this->assertVersion($plan, (int) $data['version']);
            if (! $plan->actif || ! $plan->calendrier || ! $plan->calendrier_jours) {
                throw ValidationException::withMessages(['plan' => 'Activez la fiche et enregistrez un calendrier avant validation.']);
            }
            $lines = $calendar->validateLines($plan->calendrier, $plan->calendrier_jours);
            for ($day = 1; $day <= $plan->calendrier_jours; $day++) {
                if (! collect($lines)->contains(fn (array $line): bool => $day >= $line['jour_debut'] && $day <= $line['jour_fin'] && ($day - $line['jour_debut']) % $line['intervalle'] === 0)) {
                    throw ValidationException::withMessages(['plan' => "Aucune tâche prévue à J{$day}. Complétez le suivi quotidien avant validation."]);
                }
            }
            $plan->update(['calendrier_valide_le' => now(), 'calendrier_valide_par_id' => $request->user()->id]);
        });
        $count = 0;
        $animalPlan->animaux()->where('statut', 'present')->eachById(function (Animal $animal) use ($generator, &$count): void {
            $count += $generator->genererPourDate($animal, now('Africa/Kinshasa'));
        });

        return back()->with('success', "Plan validé. {$count} tâche(s) du jour créée(s) pour les animaux ou lots rattachés.");
    }

    public function import(Request $request, AnimalPlan $animalPlan, LifecycleCalendarService $calendar): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $request->validate(['fichier' => ['required', 'file', 'max:2048', 'extensions:csv,txt'], 'duree' => ['required', 'integer', 'min:1', 'max:3650']]);
        $lines = $calendar->readCsv($request->file('fichier'), $request->integer('duree'));

        return redirect()->route('animal-plans.calendar', $animalPlan)->with('animal_calendar_import_'.$animalPlan->id, ['lignes' => $lines, 'duree' => $request->integer('duree')])
            ->with('success', 'Import chargé en aperçu. Vérifiez les opérations puis enregistrez le brouillon.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                throw new \RuntimeException('Impossible d’ouvrir le flux CSV.');
            }
            fputcsv($handle, ['tache', 'jour_debut', 'jour_fin', 'intervalle', 'phase', 'instruction', 'priorite'], ';', '"', '');
            fputcsv($handle, ['Contrôler eau, alimentation et santé', 1, 90, 1, 'Suivi quotidien', 'Observer et consigner selon le protocole validé.', 'normale'], ';', '"', '');
            fputcsv($handle, ['Bilan du cycle', 90, 90, 1, 'Fin de cycle', 'Consigner les résultats et décider de la suite.', 'normale'], ';', '"', '');
            fclose($handle);
        }, 'modele-plan-animal.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    private function metadata(Request $request, ?AnimalPlan $plan = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:48', Rule::unique('animal_plans', 'code')->ignore($plan)],
            'nom' => ['required', 'string', 'max:255'], 'espece' => ['required', Rule::in(array_keys(AnimalPlan::ESPECES))],
            'categorie' => ['required', 'string', 'max:80'], 'debut_reference' => ['required', 'string', 'max:180'],
            'actif' => ['required', 'boolean'],
        ]);
    }

    private function assertVersion(AnimalPlan $plan, int $version): void
    {
        if ($plan->calendrier_version !== $version) {
            throw ValidationException::withMessages(['version' => 'Le plan a été modifié par un autre administrateur. Rechargez la page avant de continuer.']);
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->is_admin, 403);
    }
}
