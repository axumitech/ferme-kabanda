<?php

namespace App\Http\Controllers;

use App\Models\Culture;
use App\Models\Plantation;
use App\Services\CultureCalendarService;
use App\Services\LifecycleCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CultureCalendarController extends Controller
{
    public function show(Request $request, Culture $culture): Response
    {
        return Inertia::render('cultures/calendar', [
            'culture' => $culture,
            'canEdit' => (bool) $request->user()?->is_admin,
            'importDraft' => $request->session()->pull('culture_calendar_import_'.$culture->id),
            'plantationsCount' => $culture->plantations()->whereIn('statut', ['active', 'recoltee'])->count(),
        ]);
    }

    public function update(Request $request, Culture $culture): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'duree' => ['required', 'integer', 'min:1', 'max:3650'],
            'note' => ['nullable', 'string', 'max:5000'],
            'lignes' => ['required', 'array', 'min:1', 'max:200'],
        ]);
        $lines = app(LifecycleCalendarService::class)->validateLines($data['lignes'], (int) $data['duree']);
        DB::transaction(function () use ($culture, $data, $lines): void {
            $current = Culture::query()->lockForUpdate()->findOrFail($culture->id);
            $this->assertVersion($current, (int) $data['version']);
            $current->update([
                'calendrier' => $lines,
                'calendrier_jours' => $data['duree'],
                'calendrier_note' => $data['note'] ?? null,
                'calendrier_version' => $current->calendrier_version + 1,
                'calendrier_valide_le' => null,
                'calendrier_valide_par_id' => null,
            ]);
        });

        return back()->with('success', 'Plan enregistré en brouillon. Validez-le pour activer la génération quotidienne. Les tâches déjà créées sont conservées.');
    }

    public function validatePlan(Request $request, Culture $culture, CultureCalendarService $service): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($culture, $request, $data): void {
            $current = Culture::query()->lockForUpdate()->findOrFail($culture->id);
            $this->assertVersion($current, (int) $data['version']);
            if (! $current->calendrier || ! $current->calendrier_jours) {
                throw ValidationException::withMessages(['plan' => 'Enregistrez un plan avant de le valider.']);
            }
            $lines = app(LifecycleCalendarService::class)->validateLines($current->calendrier, $current->calendrier_jours);
            for ($day = 1; $day <= $current->calendrier_jours; $day++) {
                $covered = collect($lines)->contains(fn (array $line): bool => $day >= $line['jour_debut'] && $day <= $line['jour_fin'] && ($day - $line['jour_debut']) % $line['intervalle'] === 0);
                if (! $covered) {
                    throw ValidationException::withMessages(['plan' => "Aucune tâche prévue à J{$day}. Complétez le suivi quotidien avant validation."]);
                }
            }
            $current->update(['calendrier_valide_le' => now(), 'calendrier_valide_par_id' => $request->user()->id]);
        });
        $count = 0;
        Plantation::query()->where('culture_id', $culture->id)->whereIn('statut', ['active', 'recoltee'])
            ->eachById(function (Plantation $plantation) use ($service, &$count): void {
                $count += $service->genererPourDate($plantation, now('Africa/Kinshasa'));
            });

        return back()->with('success', "Plan validé. {$count} tâche(s) du jour créée(s) pour les plantations en cours.");
    }

    public function import(Request $request, Culture $culture): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $request->validate([
            'fichier' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
            'duree' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);
        $validated = app(LifecycleCalendarService::class)->readCsv($request->file('fichier'), $request->integer('duree'));

        return redirect()->route('cultures.calendar', $culture)->with('culture_calendar_import_'.$culture->id, ['lignes' => $validated, 'duree' => $request->integer('duree')])
            ->with('success', 'Import chargé dans l’éditeur. Vérifiez les lignes puis enregistrez le brouillon. Le plan existant reste inchangé jusque-là.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                throw new \RuntimeException('Impossible d’ouvrir le flux CSV.');
            }
            fputcsv($handle, ['tache', 'jour_debut', 'jour_fin', 'intervalle', 'phase', 'instruction', 'priorite'], ';', '"', '');
            fputcsv($handle, ['Contrôler l’humidité et la santé des plants', 1, 90, 1, 'Suivi quotidien', 'Observer et consigner ; intervenir selon besoin et consignes validées.', 'normale'], ';', '"', '');
            fputcsv($handle, ['Contrôler la maturité', 70, 89, 3, 'Récolte', 'Récolter uniquement si prêt et consigner la destination.', 'normale'], ';', '"', '');
            fputcsv($handle, ['Bilan du cycle', 90, 90, 1, 'Fin de cycle', 'Consigner les résultats et préparer la suite.', 'normale'], ';', '"', '');
            fclose($handle);
        }, 'modele-plan-culture.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function assertVersion(Culture $culture, int $version): void
    {
        if ($culture->calendrier_version !== $version) {
            throw ValidationException::withMessages(['version' => 'Le plan a été modifié par un autre administrateur. Rechargez la page avant de continuer.']);
        }
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->is_admin, 403);
    }
}
