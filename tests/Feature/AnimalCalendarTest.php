<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\AnimalPlan;
use App\Models\Tache;
use App\Models\User;
use App\Services\AnimalCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AnimalCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-10-10 10:00:00', 'Africa/Kinshasa'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $changes */
    private function plan(array $changes = []): AnimalPlan
    {
        return AnimalPlan::query()->create(array_merge([
            'code' => 'TEST', 'nom' => 'Plan test', 'espece' => 'porc', 'categorie' => 'Porc',
            'debut_reference' => 'Entrée en loge', 'actif' => true, 'calendrier_jours' => 5,
            'calendrier_version' => 1, 'calendrier' => [$this->line()],
        ], $changes));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function line(array $changes = []): array
    {
        return array_merge(['id' => 'daily', 'tache' => 'Observer', 'jour_debut' => 1, 'jour_fin' => 5, 'intervalle' => 1, 'phase' => 'Suivi', 'instruction' => 'Consigner.', 'priorite' => 'normale'], $changes);
    }

    /** @param array<string, mixed> $changes */
    private function animal(AnimalPlan $plan, array $changes = []): Animal
    {
        return Animal::query()->create(array_merge([
            'code' => 'P-001', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 4, 'statut' => 'present',
            'animal_plan_id' => $plan->id, 'plan_debut' => '2026-10-10', 'animal_plan_cycle' => 1,
        ], $changes));
    }

    public function test_catalogue_plans_are_complete_drafts(): void
    {
        $this->assertGreaterThan(0, AnimalPlan::query()->count());
        foreach (AnimalPlan::all() as $plan) {
            $this->assertNull($plan->calendrier_valide_le);
            for ($day = 1; $day <= $plan->calendrier_jours; $day++) {
                $this->assertTrue(collect($plan->calendrier)->contains(fn ($line) => $day >= $line['jour_debut'] && $day <= $line['jour_fin'] && ($day - $line['jour_debut']) % $line['intervalle'] === 0), "{$plan->code} J{$day}");
            }
        }
    }

    public function test_only_admin_can_change_a_plan(): void
    {
        $plan = $this->plan();
        $this->actingAs(User::factory()->create(['is_admin' => false]));

        $this->get("/referentiel-animaux/{$plan->id}/planning")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('animal-plans/calendar')->where('canEdit', false));
        $this->get('/referentiel-animaux/create')->assertForbidden();
        $this->post('/referentiel-animaux', [])->assertForbidden();
        $this->put("/referentiel-animaux/{$plan->id}/planning", [])->assertForbidden();
        $this->post("/referentiel-animaux/{$plan->id}/planning/import", [])->assertForbidden();
        $this->post("/referentiel-animaux/{$plan->id}/planning/valider", ['version' => 1])->assertForbidden();
    }

    public function test_validation_creates_today_tasks_once_and_an_edit_requires_a_new_validation(): void
    {
        $plan = $this->plan();
        $animal = $this->animal($plan);
        $service = app(AnimalCalendarService::class);
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->assertSame(0, $service->genererPourDate($animal, today()));
        $this->post("/referentiel-animaux/{$plan->id}/planning/valider", ['version' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $service->genererPourDate($animal, today()));
        $this->assertDatabaseCount('taches', 1);
        $this->assertDatabaseHas('taches', ['animal_id' => $animal->id, 'animal_plan_key' => 'daily', 'animal_plan_version' => 1]);

        $this->put("/referentiel-animaux/{$plan->id}/planning", ['version' => 1, 'duree' => 5, 'lignes' => [$this->line(['tache' => 'Peser'])]])->assertSessionHasNoErrors();
        $this->assertNull($plan->fresh()->calendrier_valide_le);
        $this->assertSame(0, $service->genererPourDate($animal, today()->addDay()));
        $this->assertStringStartsWith('Observer', Tache::query()->firstOrFail()->titre);
    }

    public function test_daily_command_is_idempotent_and_respects_the_cycle_bounds(): void
    {
        $animal = $this->animal($this->plan(['calendrier_valide_le' => now()]));
        $service = app(AnimalCalendarService::class);

        $this->artisan('taches:generer', ['--date' => '2026-10-10'])->assertSuccessful();
        $this->artisan('taches:generer', ['--date' => '2026-10-10'])->assertSuccessful();
        $this->assertDatabaseCount('taches', 1);
        $this->assertSame(0, $service->genererPourDate($animal, Carbon::parse('2026-10-09')));
        $this->assertSame(1, $service->genererPourDate($animal, Carbon::parse('2026-10-14')));
        $this->assertSame(0, $service->genererPourDate($animal, Carbon::parse('2026-10-15')));
    }

    public function test_animals_out_of_the_register_or_on_an_inactive_plan_receive_no_task(): void
    {
        $plan = $this->plan(['calendrier_valide_le' => now()]);
        $sorti = $this->animal($plan, ['statut' => 'sorti']);
        $present = $this->animal($plan, ['code' => 'P-002']);
        $service = app(AnimalCalendarService::class);

        $this->assertSame(0, $service->genererPourDate($sorti, today()));
        $plan->update(['actif' => false]);
        $this->assertSame(0, $service->genererPourDate($present, today()));
    }

    public function test_restarting_a_plan_opens_a_new_cycle_and_keeps_the_history(): void
    {
        $plan = $this->plan(['calendrier_valide_le' => now()]);
        $animal = $this->animal($plan);
        app(AnimalCalendarService::class)->genererPourDate($animal, today());
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->put("/animaux/{$animal->id}", [
            'code' => 'P-001', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 4,
            'animal_plan_id' => $plan->id, 'plan_debut' => '2026-10-09',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, $animal->fresh()->animal_plan_cycle);
        $this->assertSame([1, 2], Tache::query()->orderBy('animal_plan_cycle')->pluck('animal_plan_cycle')->map(fn ($cycle) => (int) $cycle)->all());
    }

    public function test_a_plan_of_another_species_is_refused(): void
    {
        $plan = $this->plan(['espece' => 'bovin']);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->post('/animaux', [
            'code' => 'P-003', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 1,
            'animal_plan_id' => $plan->id, 'plan_debut' => '2026-10-10',
        ])->assertSessionHasErrors('animal_plan_id');
    }

    public function test_csv_import_is_only_a_preview(): void
    {
        $plan = $this->plan();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $csv = "tache;jour_debut;jour_fin;intervalle;phase;instruction;priorite\nContrôle;1;5;1;Suivi;Observer;normale\n";

        $this->post("/referentiel-animaux/{$plan->id}/planning/import", ['fichier' => UploadedFile::fake()->createWithContent('plan.csv', $csv), 'duree' => 5])
            ->assertRedirect(route('animal-plans.calendar', $plan));
        $this->get(route('animal-plans.calendar', $plan))
            ->assertInertia(fn (Assert $page) => $page->where('importDraft.lignes.0.tache', 'Contrôle'));
        $this->assertSame('Observer', $plan->fresh()->calendrier[0]['tache']);
    }
}
