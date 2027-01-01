<?php

namespace Tests\Feature;

use App\Models\Culture;
use App\Models\Plantation;
use App\Models\Tache;
use App\Models\User;
use App\Services\CultureCalendarService;
use App\Services\PlantationService;
use Database\Seeders\CultureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CultureCalendarTest extends TestCase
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

    private function culture(): Culture
    {
        return Culture::query()->create([
            'code' => 'TEST', 'nom' => 'Culture test', 'unite_recolte' => 'kg', 'unite_travail' => 'planches',
            'calendrier_jours' => 5, 'calendrier_version' => 1,
            'calendrier' => [$this->line()], 'actif' => true,
        ]);
    }

    private function line(array $changes = []): array
    {
        return array_merge(['id' => 'daily', 'tache' => 'Observer', 'jour_debut' => 1, 'jour_fin' => 5, 'intervalle' => 1, 'phase' => 'Suivi', 'instruction' => 'Consigner les observations.', 'priorite' => 'normale'], $changes);
    }

    private function plantation(Culture $culture, array $changes = []): Plantation
    {
        return Plantation::query()->create(array_merge(['reference' => 'PLT-TEST', 'culture_id' => $culture->id, 'lieu' => 'P1', 'j0' => '2026-10-10', 'statut' => 'active'], $changes));
    }

    public function test_default_plans_cover_every_day_of_all_fourteen_cycles_and_remain_drafts(): void
    {
        $this->seed(CultureSeeder::class);
        $this->assertDatabaseCount('cultures', 14);
        foreach (Culture::all() as $culture) {
            $this->assertNull($culture->calendrier_valide_le);
            $this->assertNotEmpty($culture->calendrier);
            for ($day = 1; $day <= $culture->calendrier_jours; $day++) {
                $this->assertTrue(collect($culture->calendrier)->contains(fn ($line) => $day >= $line['jour_debut'] && $day <= $line['jour_fin'] && ($day - $line['jour_debut']) % $line['intervalle'] === 0), "{$culture->code} J{$day}");
            }
        }
        $culture = Culture::first();
        $culture->update(['calendrier_note' => 'Personnalisé']);
        $this->seed(CultureSeeder::class);
        $this->assertSame('Personnalisé', $culture->fresh()->calendrier_note);
    }

    public function test_plan_can_be_read_by_users_but_only_admin_can_save_import_or_validate(): void
    {
        $culture = $this->culture();
        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->get("/cultures/{$culture->id}/planning")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('cultures/calendar')->where('canEdit', false));
        $this->put("/cultures/{$culture->id}/planning", [])->assertForbidden();
        $this->post("/cultures/{$culture->id}/planning/valider", ['version' => 1])->assertForbidden();
        $this->post("/cultures/{$culture->id}/planning/import", [])->assertForbidden();
    }

    public function test_validation_generates_today_and_edit_requires_revalidation_preserving_history(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $culture = $this->culture();
        $plantation = $this->plantation($culture);
        $service = app(CultureCalendarService::class);
        $this->assertSame(0, $service->genererPourDate($plantation, today()));
        $this->actingAs($admin)->post("/cultures/{$culture->id}/planning/valider", ['version' => 1])->assertRedirect();
        $task = Tache::firstOrFail();
        $this->assertSame(0, $service->genererPourDate($plantation, today()));
        $this->put("/cultures/{$culture->id}/planning", ['version' => 1, 'duree' => 5, 'note' => 'Modifié', 'lignes' => [$this->line(['tache' => 'Nouvelle consigne'])]])->assertRedirect();
        $this->assertNull($culture->fresh()->calendrier_valide_le);
        $this->assertSame(0, $service->genererPourDate($plantation, today()->addDay()));
        $this->assertSame($task->titre, $task->fresh()->titre);
        $this->post("/cultures/{$culture->id}/planning/valider", ['version' => 2])->assertRedirect();
        $this->assertDatabaseCount('taches', 1);
        $this->assertSame(1, $service->genererPourDate($plantation, today()->addDay()));
        $this->assertDatabaseHas('taches', ['plantation_id' => $plantation->id, 'culture_plan_version' => 2]);
    }

    public function test_daily_command_respects_j1_intervals_future_and_completed_cycles_without_duplicates(): void
    {
        $culture = $this->culture();
        $culture->update(['calendrier_valide_le' => now(), 'calendrier' => [$this->line(), $this->line(['id' => 'interval', 'tache' => 'Entretien', 'jour_debut' => 2, 'jour_fin' => 4, 'intervalle' => 2])]]);
        $plantation = $this->plantation($culture);
        $service = app(CultureCalendarService::class);
        $this->assertSame(0, $service->genererPourDate($plantation, Carbon::parse('2026-10-09')));
        $this->artisan('taches:generer', ['--date' => '2026-10-10'])->assertSuccessful();
        $this->artisan('taches:generer', ['--date' => '2026-10-10'])->assertSuccessful();
        $this->assertDatabaseCount('taches', 1);
        $this->assertSame(2, $service->genererPourDate($plantation, Carbon::parse('2026-10-11')));
        $this->assertSame(1, $service->genererPourDate($plantation, Carbon::parse('2026-10-12')));
        $plantation->update(['statut' => 'recoltee']);
        $this->assertSame(2, $service->genererPourDate($plantation, Carbon::parse('2026-10-13')));
        $this->assertSame(1, $service->genererPourDate($plantation, Carbon::parse('2026-10-14')));
        $this->assertSame(0, $service->genererPourDate($plantation, Carbon::parse('2026-10-15')));
        $plantation->update(['statut' => 'terminee']);
        $this->assertSame(0, $service->genererPourDate($plantation, Carbon::parse('2026-10-10')));
        $this->assertDatabaseCount('taches', 7);
    }

    public function test_new_plantation_uses_validated_culture_calendar_immediately(): void
    {
        $culture = $this->culture();
        $culture->update(['calendrier_valide_le' => now()]);
        $plantation = app(PlantationService::class)->planter(['culture_id' => $culture->id, 'lieu' => 'P2', 'j0' => '2026-10-10']);
        $this->assertDatabaseHas('taches', ['plantation_id' => $plantation->id, 'culture_plan_key' => 'daily']);
        $future = app(PlantationService::class)->planter(['culture_id' => $culture->id, 'lieu' => 'P3', 'j0' => '2026-10-20']);
        $this->assertSame(0, $future->taches()->count());
    }

    public function test_csv_is_previewed_without_overwriting_and_invalid_rows_are_rejected(): void
    {
        $culture = $this->culture();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $csv = "tache;jour_debut;jour_fin;intervalle;phase;instruction;priorite\nContrôle;1;5;1;Suivi;Observer;normale\n";
        $response = $this->post("/cultures/{$culture->id}/planning/import", ['fichier' => UploadedFile::fake()->createWithContent('plan.csv', $csv), 'duree' => 5]);
        $response->assertRedirect(route('cultures.calendar', $culture));
        $this->get(route('cultures.calendar', $culture))->assertInertia(fn (Assert $page) => $page->where('importDraft.lignes.0.tache', 'Contrôle')->where('importDraft.duree', 5));
        $this->assertSame('Observer', $culture->fresh()->calendrier[0]['tache']);
        $this->post("/cultures/{$culture->id}/planning/import", ['fichier' => UploadedFile::fake()->createWithContent('plan.csv', str_replace(';1;5;1;', ';1;7;0;', $csv)), 'duree' => 5])->assertSessionHasErrors();
        $this->assertSame('Observer', $culture->fresh()->calendrier[0]['tache']);
    }

    public function test_incomplete_invalid_or_stale_plan_cannot_be_activated(): void
    {
        $culture = $this->culture();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->put("/cultures/{$culture->id}/planning", ['version' => 1, 'duree' => 5, 'lignes' => [$this->line(['jour_debut' => 4, 'jour_fin' => 2])]])->assertSessionHasErrors();
        $this->put("/cultures/{$culture->id}/planning", ['version' => 0, 'duree' => 5, 'lignes' => [$this->line()]])->assertSessionHasErrors('version');
        $culture->update(['calendrier' => [$this->line(['jour_debut' => 2])]]);
        $this->post("/cultures/{$culture->id}/planning/valider", ['version' => 1])->assertSessionHasErrors('plan');
        $this->assertNull($culture->fresh()->calendrier_valide_le);
    }

    public function test_crop_day_uses_kinshasa_calendar_dates_without_a_timezone_shift(): void
    {
        $culture = $this->culture();
        $culture->update(['calendrier_valide_le' => now(), 'calendrier' => [$this->line(['jour_debut' => 2, 'jour_fin' => 2])]]);
        $plantation = $this->plantation($culture);
        $service = app(CultureCalendarService::class);
        $this->assertSame(0, $service->genererPourDate($plantation, Carbon::parse('2026-10-10 23:59:00', 'Africa/Kinshasa')));
        $this->assertSame(1, $service->genererPourDate($plantation, Carbon::parse('2026-10-11 00:01:00', 'Africa/Kinshasa')));
        $this->assertDatabaseHas('taches', ['date_due' => '2026-10-11 00:00:00']);
    }

    public function test_simulation_previews_crop_tasks_without_creating_them(): void
    {
        $culture = $this->culture();
        $culture->update(['calendrier_valide_le' => now()]);
        $this->plantation($culture);
        $this->artisan('taches:generer', ['--date' => '2026-10-10', '--test' => true])
            ->expectsOutput('[test] PLT-TEST - 1 tâche(s) culturales dues')->assertSuccessful();
        $this->assertDatabaseCount('taches', 0);
    }

    public function test_two_same_named_operations_have_distinct_occurrences(): void
    {
        $culture = $this->culture();
        $culture->update(['calendrier_valide_le' => now(), 'calendrier' => [$this->line(), $this->line(['id' => 'second'])]]);
        $plantation = $this->plantation($culture);
        $service = app(CultureCalendarService::class);
        $this->assertSame(2, $service->genererPourDate($plantation, today()));
        $this->assertSame(0, $service->genererPourDate($plantation, today()));
        $this->assertDatabaseCount('taches', 2);
    }
}
