<?php

namespace App\Services;

use App\Enums\Priorite;
use App\Enums\SourceTache;
use App\Models\Culture;
use App\Models\Departement;
use App\Models\Plantation;
use App\Models\Tache;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type CalendarLine array{id: string, tache: string, jour_debut: int, jour_fin: int, intervalle: int, phase: string, instruction: string, priorite: string}
 * @phpstan-type CalendarTemplate array{duree: int, lignes: list<CalendarLine>, note: string, sources: list<string>}
 */
class CultureCalendarService
{
    public function __construct(private TacheService $taches) {}

    /** @return CalendarTemplate|null */
    public function template(string $code): ?array
    {
        $contents = file_get_contents(resource_path('data/culture-calendars.json'));
        if ($contents === false) {
            throw new \RuntimeException('Catalogue des calendriers culturaux introuvable.');
        }
        /** @var array<string, CalendarTemplate> $catalogue */
        $catalogue = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);

        return $catalogue[$code] ?? null;
    }

    public function initialiser(Culture $culture): void
    {
        if ($culture->calendrier !== null || ! $plan = $this->template($culture->code)) {
            return;
        }
        $culture->update([
            'calendrier' => $plan['lignes'],
            'calendrier_jours' => $plan['duree'],
            'calendrier_note' => $plan['note'],
            'calendrier_sources' => $plan['sources'],
            'calendrier_version' => 1,
        ]);
    }

    public function genererPourDate(Plantation $plantation, CarbonInterface $date, bool $simulation = false): int
    {
        // The culture lock serializes generation with plan edits and validation.
        return DB::transaction(function () use ($plantation, $date, $simulation): int {
            $culture = Culture::query()->lockForUpdate()->findOrFail($plantation->culture_id);
            $current = Plantation::query()->lockForUpdate()->findOrFail($plantation->id);
            if (! in_array($current->statut, ['active', 'recoltee'], true)
                || ! $culture->actif || ! $culture->calendrier_valide_le || ! $culture->calendrier) {
                return 0;
            }
            $start = Carbon::parse($current->j0->toDateString(), 'Africa/Kinshasa')->startOfDay();
            $target = Carbon::parse($date->toDateString(), 'Africa/Kinshasa')->startOfDay();
            $day = (int) $start->diffInDays($target, false) + 1;
            if ($day < 1 || $day > $culture->calendrier_jours) {
                return 0;
            }
            $count = 0;
            $departmentId = Departement::query()->where('code', 'AGR')->value('id');
            foreach ($culture->calendrier as $line) {
                if ($day < $line['jour_debut'] || $day > $line['jour_fin'] || ($day - $line['jour_debut']) % $line['intervalle'] !== 0) {
                    continue;
                }
                if (Tache::query()->where('plantation_id', $current->id)->where('culture_plan_key', $line['id'])->whereDate('date_due', $date)->exists()) {
                    continue;
                }
                if ($simulation) {
                    $count++;

                    continue;
                }
                $this->taches->creer([
                    'source' => SourceTache::CalendrierCultural,
                    'titre' => "{$line['tache']} — {$culture->nom} {$current->lieu}",
                    'description' => "{$current->reference} · J{$day}/{$culture->calendrier_jours} · {$line['phase']} · plan v{$culture->calendrier_version}",
                    'instruction' => $line['instruction'],
                    'lieu' => $current->lieu,
                    'site_id' => $current->site_id,
                    'departement_id' => $departmentId,
                    'plantation_id' => $current->id,
                    'culture_plan_key' => $line['id'],
                    'culture_plan_version' => $culture->calendrier_version,
                    'date_due' => $date->toDateString(),
                    'priorite' => Priorite::from($line['priorite']),
                ], $current);
                $count++;
            }

            return $count;
        });
    }
}
