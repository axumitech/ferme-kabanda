<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VenteAnimalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($this->admin);
    }

    private function animal(int $effectif = 1): Animal
    {
        return Animal::query()->create([
            'code' => 'P-'.$effectif, 'espece' => 'porc', 'categorie' => 'Porc en finition',
            'effectif' => $effectif, 'statut' => 'present', 'poids' => 100,
        ]);
    }

    private function vente(): Vente
    {
        $this->post('/ventes', ['date' => today()->toDateString(), 'client_libre' => 'Client', 'devise' => 'USD'])->assertSessionHasNoErrors();

        return Vente::query()->latest('id')->firstOrFail();
    }

    /** @param array<string, mixed> $changes */
    private function ligne(Vente $vente, Animal $animal, array $changes = []): void
    {
        $this->post("/ventes/{$vente->id}/lignes", $this->donnees($animal, $changes))->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function donnees(Animal $animal, array $changes = []): array
    {
        return array_merge(['nature' => 'animal_sur_pied', 'animal_id' => $animal->id, 'unite' => 'kg', 'prix_unitaire' => 3], $changes);
    }

    private function traiter(Animal $animal, int $jours): void
    {
        $this->post("/animaux/{$animal->id}/traiter", [
            'type' => 'traitement', 'produit' => 'Antibiotique', 'lot_produit' => 'L1', 'dose' => '2 ml',
            'voie' => 'IM', 'dar_jours' => $jours, 'date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
    }

    public function test_delivery_is_refused_when_a_treatment_was_recorded_after_the_draft(): void
    {
        $animal = $this->animal();
        $vente = $this->vente();
        $this->ligne($vente, $animal);
        $this->traiter($animal, 20);

        $this->post("/ventes/{$vente->id}/livrer")->assertSessionHasErrors('action');
        $this->assertSame('brouillon', $vente->fresh()->statut);
        $this->assertNull($vente->fresh()->bon_livraison);
        $this->assertSame('present', $animal->fresh()->statut);

        $this->travel(21)->days();
        $this->post("/ventes/{$vente->id}/livrer")->assertSessionHasNoErrors();
        $this->assertSame('livree', $vente->fresh()->statut);
        $this->assertSame('sorti', $animal->fresh()->statut);
    }

    public function test_the_longest_withdrawal_period_wins(): void
    {
        $animal = $this->animal();
        $this->traiter($animal, 30);
        $this->traiter($animal, 2);
        $this->travel(5)->days();

        $this->post('/ventes/'.$this->vente()->id.'/lignes', $this->donnees($animal))->assertSessionHasErrors('action');
    }

    #[DataProvider('motifsConsommation')]
    public function test_register_exit_respects_the_withdrawal_period(string $motif): void
    {
        $animal = $this->animal();
        $this->traiter($animal, 20);

        $this->post("/animaux/{$animal->id}/sortir", ['motif' => $motif])->assertSessionHasErrors('motif');
        $this->assertSame('present', $animal->fresh()->statut);
    }

    /** @return array<string, array{string}> */
    public static function motifsConsommation(): array
    {
        return ['vente' => ['VENTE'], 'abattage' => ['ABATTAGE']];
    }

    public function test_a_death_can_be_recorded_during_the_withdrawal_period_but_only_once(): void
    {
        $animal = $this->animal();
        $this->traiter($animal, 20);

        $this->post("/animaux/{$animal->id}/sortir", ['motif' => 'MORTALITÉ'])->assertSessionHasNoErrors();
        $this->assertSame('mort', $animal->fresh()->statut);
        $this->post("/animaux/{$animal->id}/sortir", ['motif' => 'TRANSFERT'])->assertSessionHasErrors('motif');
        $this->assertSame('mort', $animal->fresh()->statut);
    }

    public function test_an_animal_is_delivered_only_once(): void
    {
        $animal = $this->animal();
        [$premiere, $seconde] = [$this->vente(), $this->vente()];
        $this->ligne($premiere, $animal);
        $this->ligne($seconde, $animal);

        $this->post("/ventes/{$premiere->id}/livrer")->assertSessionHasNoErrors();
        $this->post("/ventes/{$seconde->id}/livrer")->assertSessionHasErrors('action');

        $this->assertSame('brouillon', $seconde->fresh()->statut);
        $this->assertSame($premiere->id, (int) $animal->fresh()->vente_id);
    }

    public function test_selling_part_of_a_lot_keeps_the_rest_on_the_register(): void
    {
        $lot = $this->animal(10);
        $vente = $this->vente();
        $this->ligne($vente, $lot, ['tetes' => 3, 'poids_vif' => 300, 'unite' => 'tête', 'prix_unitaire' => 50]);
        $this->assertEquals(150, (float) $vente->fresh()->montant);

        $this->post("/ventes/{$vente->id}/livrer")->assertSessionHasNoErrors();
        $this->assertSame('present', $lot->fresh()->statut);
        $this->assertSame(7, (int) $lot->fresh()->effectif);

        $solde = $this->vente();
        $this->ligne($solde, $lot, ['tetes' => 7, 'poids_vif' => 700]);
        $this->post("/ventes/{$solde->id}/livrer")->assertSessionHasNoErrors();
        $this->assertSame('sorti', $lot->fresh()->statut);
    }

    public function test_a_lot_requires_a_valid_head_count(): void
    {
        $lot = $this->animal(10);
        $url = '/ventes/'.$this->vente()->id.'/lignes';

        $this->post($url, $this->donnees($lot, ['poids_vif' => 300]))->assertSessionHasErrors('action');
        $this->post($url, $this->donnees($lot, ['poids_vif' => 300, 'tetes' => 11]))->assertSessionHasErrors('action');
        $this->post($url, $this->donnees($lot, ['tetes' => 2]))->assertSessionHasErrors('action');
    }

    public function test_drafts_cannot_together_deliver_more_heads_than_the_lot_holds(): void
    {
        $lot = $this->animal(10);
        [$premiere, $seconde] = [$this->vente(), $this->vente()];
        $this->ligne($premiere, $lot, ['tetes' => 6, 'poids_vif' => 600]);
        $this->ligne($seconde, $lot, ['tetes' => 6, 'poids_vif' => 600]);

        $this->post("/ventes/{$premiere->id}/livrer")->assertSessionHasNoErrors();
        $this->post("/ventes/{$seconde->id}/livrer")->assertSessionHasErrors('action');
        $this->assertSame(4, (int) $lot->fresh()->effectif);
    }
}
