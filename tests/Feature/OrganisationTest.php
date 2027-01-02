<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Departement;
use App\Models\Loge;
use App\Models\SeuilAutorisation;
use App\Models\Site;
use App\Models\User;
use App\Services\DoAService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganisationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_an_admin_manages_sites_and_departments_whose_codes_stay_fixed(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/organisation/sites', ['code' => 'K3', 'nom' => 'Ferme 3', 'type' => 'ferme', 'actif' => true])->assertSessionHasNoErrors();
        $this->post('/admin/organisation/sites', ['code' => 'K3', 'nom' => 'Doublon', 'type' => 'ferme', 'actif' => true])->assertSessionHasErrors('code');
        $this->post('/admin/organisation/departements', ['code' => 'IT', 'nom' => 'Informatique', 'actif' => true])->assertSessionHasNoErrors();

        $site = Site::query()->where('code', 'K3')->firstOrFail();
        $this->put("/admin/organisation/sites/{$site->id}", ['code' => 'ZZ', 'nom' => 'Renommée', 'type' => 'bureau', 'actif' => false])->assertSessionHasNoErrors();
        $this->assertSame(['K3', 'Renommée', 'bureau', false], [$site->refresh()->code, $site->nom, $site->type, $site->actif]);
        $this->get('/admin/organisation')->assertInertia(fn (Assert $page) => $page
            ->component('admin/organisation')->has('sites', 1)->has('departements', 1)->where('seuilsDefinis', false));
    }

    public function test_an_entity_with_active_members_cannot_be_deactivated(): void
    {
        $chef = User::factory()->duDepartement('AGR')->create(['actif' => true]);
        $departement = Departement::query()->findOrFail($chef->departement_id);

        $this->actingAs($this->admin())->put("/admin/organisation/departements/{$departement->id}", ['nom' => 'Agri', 'actif' => false])->assertSessionHasErrors('actif');
        $this->assertTrue($departement->fresh()->actif);
    }

    public function test_thresholds_need_the_direction_agreement_and_drive_the_delegation(): void
    {
        $grille = fn (int $n3, int $n2): array => ['depense' => ['niveau3' => $n3, 'niveau2' => $n2], 'sortie_stock' => ['niveau3' => 50, 'niveau2' => 500]];
        $this->actingAs($this->admin());

        $this->put('/admin/organisation/seuils', ['seuils' => $grille(100, 1000), 'valide_par_direction' => false])->assertSessionHasErrors('valide_par_direction');
        $this->put('/admin/organisation/seuils', ['seuils' => $grille(100, 10), 'valide_par_direction' => true])->assertSessionHasErrors('seuils.depense.niveau2');
        $this->assertSame(0, SeuilAutorisation::query()->count());

        $this->put('/admin/organisation/seuils', ['seuils' => $grille(100, 1000), 'valide_par_direction' => true])->assertSessionHasNoErrors();
        $doa = app(DoAService::class);
        $this->assertSame([3, 2, 1, 2], [$doa->niveauRequis(100), $doa->niveauRequis(100.01), $doa->niveauRequis(1000.01), $doa->niveauRequis(60, 'sortie_stock')]);
        $this->assertDatabaseHas('journal_audit', ['auditable_type' => SeuilAutorisation::class, 'action' => 'cree']);
    }

    public function test_only_admins_open_the_organisation_screen(): void
    {
        $this->actingAs(User::factory()->duDepartement('DG', 1)->create())->get('/admin/organisation')->assertForbidden();
    }

    public function test_the_breeding_lead_manages_loges_and_cannot_close_an_occupied_one(): void
    {
        $this->actingAs(User::factory()->duDepartement('BTA')->create());
        $donnees = ['atelier' => 'Porcherie', 'numero' => 'L1', 'type' => 'engraissement', 'capacite' => 10, 'site_id' => null, 'actif' => true];
        $this->post('/loges', $donnees)->assertSessionHasNoErrors();
        $this->post('/loges', $donnees)->assertSessionHasErrors('numero');
        $this->post('/loges', [...$donnees, 'atelier' => 'Étable'])->assertSessionHasNoErrors();

        $loge = Loge::query()->where('atelier', 'Porcherie')->firstOrFail();
        $animal = Animal::query()->create(['code' => 'P-1', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 4, 'statut' => 'present', 'loge_id' => $loge->id]);
        $this->get('/loges')->assertInertia(fn (Assert $page) => $page->where('loges.0.occupation', 4));
        $this->put("/loges/{$loge->id}", [...$donnees, 'actif' => false])->assertSessionHasErrors('actif');
        $animal->update(['statut' => 'vendu']);
        $this->put("/loges/{$loge->id}", [...$donnees, 'actif' => false])->assertSessionHasNoErrors();
        $this->assertFalse($loge->fresh()->actif);
    }
}
