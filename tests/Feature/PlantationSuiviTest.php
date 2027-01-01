<?php

namespace Tests\Feature;

use App\Models\Culture;
use App\Models\Plantation;
use App\Models\Recolte;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlantationSuiviTest extends TestCase
{
    use RefreshDatabase;

    private Plantation $plantation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $culture = Culture::query()->create(['code' => 'TOM', 'nom' => 'Tomate', 'unite_recolte' => 'kg', 'unite_travail' => 'planches', 'actif' => true]);
        $this->plantation = Plantation::query()->create(['reference' => 'PLT-1', 'culture_id' => $culture->id, 'lieu' => 'A', 'j0' => today()->subDays(60), 'statut' => 'active']);
    }

    private function recolteTerrain(string $uuid): TestResponse
    {
        return $this->postJson('/terrain/api/synchroniser', ['enregistrements' => [[
            'uuid' => $uuid, 'type' => 'recolte',
            'donnees' => ['plantation_id' => $this->plantation->id, 'date' => today()->toDateString(), 'quantite' => 5, 'canal_commercial' => Recolte::CANAUX[0]],
        ]]])->assertOk();
    }

    private function traiter(int $dar): TestResponse
    {
        return $this->post("/plantations/{$this->plantation->id}/traiter", [
            'date' => today()->toDateString(), 'produit' => 'Produit A', 'dose_valeur' => 1,
            'dose_unite' => 'ml/planche', 'dar_jours' => $dar, 'epi_porte' => true,
        ]);
    }

    public function test_field_notebook_can_send_several_harvests(): void
    {
        $this->recolteTerrain('r1')->assertJsonPath('resultats.0.accepte', true);
        $this->assertSame('recoltee', $this->plantation->fresh()->statut);

        $this->getJson('/terrain/api/reference')->assertJsonPath('reference.plantations.0.id', $this->plantation->id);
        $this->recolteTerrain('r2')->assertJsonPath('resultats.0.accepte', true);
        $this->assertSame(2, $this->plantation->recoltes()->count());
    }

    public function test_a_treatment_after_the_first_harvest_is_recorded_and_blocks_the_next_one(): void
    {
        $this->recolteTerrain('r1');

        $this->traiter(7)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $this->plantation->traitements()->count());

        $reponse = $this->recolteTerrain('r2')->assertJsonPath('resultats.0.accepte', false);
        $this->assertStringContainsString('RÉCOLTE REFUSÉE', $reponse->json('resultats.0.message'));
    }

    public function test_a_closed_plantation_accepts_neither_harvest_nor_treatment(): void
    {
        $this->post("/plantations/{$this->plantation->id}/terminer", ['motif' => 'Fin de cycle'])->assertRedirect();

        $reponse = $this->recolteTerrain('r1')->assertJsonPath('resultats.0.accepte', false);
        $this->assertStringContainsString('clôturée', $reponse->json('resultats.0.message'));
        $this->post("/plantations/{$this->plantation->id}/recolter", ['date' => today()->toDateString(), 'quantite' => 5, 'unite' => 'kg', 'canal_commercial' => Recolte::CANAUX[0]])->assertSessionHasErrors('date');
        $this->traiter(7)->assertStatus(422);
        $this->assertSame(0, $this->plantation->recoltes()->count());
    }
}
