<?php

namespace App\Services;

use App\Enums\Priorite;
use App\Enums\SourceTache;
use App\Models\Animal;
use App\Models\AnimalPlan;
use App\Models\Departement;
use App\Models\Tache;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnimalCalendarService
{
    public function __construct(private TacheService $taches) {}

    public function genererPourDate(Animal $animal, CarbonInterface $date, bool $simulation = false): int
    {
        if (! $animal->animal_plan_id) {
            return 0;
        }

        return DB::transaction(function () use ($animal, $date, $simulation): int {
            $plan = AnimalPlan::query()->lockForUpdate()->find($animal->animal_plan_id);
            $current = Animal::query()->lockForUpdate()->findOrFail($animal->id);
            if (! $plan || $current->animal_plan_id !== $plan->id || $current->statut !== 'present'
                || ! $current->plan_debut || $current->espece !== $plan->espece
                || ! $plan->actif || ! $plan->calendrier_valide_le || ! $plan->calendrier) {
                return 0;
            }
            $start = Carbon::parse($current->plan_debut->toDateString(), 'Africa/Kinshasa')->startOfDay();
            $target = Carbon::parse($date->toDateString(), 'Africa/Kinshasa')->startOfDay();
            $day = (int) $start->diffInDays($target, false) + 1;
            if ($day < 1 || $day > $plan->calendrier_jours) {
                return 0;
            }
            $count = 0;
            $departmentId = Departement::query()->where('code', 'BTA')->value('id');
            $location = $current->loge ? "{$current->loge->atelier} · loge {$current->loge->numero}" : $current->atelier;
            foreach ($plan->calendrier as $line) {
                if ($day < $line['jour_debut'] || $day > $line['jour_fin'] || ($day - $line['jour_debut']) % $line['intervalle'] !== 0) {
                    continue;
                }
                if (Tache::query()->where('animal_id', $current->id)->where('animal_plan_cycle', $current->animal_plan_cycle)
                    ->where('animal_plan_key', $line['id'])->whereDate('date_due', $date)->exists()) {
                    continue;
                }
                if ($simulation) {
                    $count++;

                    continue;
                }
                $this->taches->creer([
                    'source' => SourceTache::CalendrierAnimal,
                    'titre' => "{$line['tache']} — {$current->code}",
                    'description' => "{$plan->nom} · J{$day}/{$plan->calendrier_jours} · {$line['phase']} · {$current->effectif} animal(aux) · cycle {$current->animal_plan_cycle} · plan v{$plan->calendrier_version}",
                    'instruction' => $line['instruction'], 'lieu' => $location,
                    'site_id' => $current->site_id, 'departement_id' => $departmentId,
                    'animal_id' => $current->id, 'animal_plan_key' => $line['id'],
                    'animal_plan_version' => $plan->calendrier_version, 'animal_plan_cycle' => $current->animal_plan_cycle,
                    'date_due' => $date->toDateString(), 'priorite' => Priorite::from($line['priorite']),
                ], $current);
                $count++;
            }

            return $count;
        });
    }
}
