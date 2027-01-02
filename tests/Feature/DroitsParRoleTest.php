<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Departement;
use App\Models\Requisition;
use App\Models\SeuilAutorisation;
use App\Models\Site;
use App\Models\Unite;
use App\Models\User;
use App\Services\DroitsService;
use App\Services\MagasinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DroitsParRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function site(string $code, string $type = 'ferme'): Site
    {
        return Site::query()->create(['code' => $code, 'nom' => $code, 'type' => $type, 'actif' => true]);
    }

    private function requisition(User $demandeur, array $valeurs = []): Requisition
    {
        return Requisition::query()->create([
            'reference' => 'RQ-'.fake()->unique()->numberBetween(1, 99999), 'type' => 'CSH', 'objet' => 'Petite caisse', 'montant' => 50, 'valeur' => 50,
            'niveau_requis' => 3, 'statut' => 'demandee', 'demandeur_id' => $demandeur->id, ...$valeurs,
        ]);
    }

    private function seuils(): void
    {
        foreach (['depense', 'sortie_stock'] as $type) {
            SeuilAutorisation::query()->create(['niveau' => 3, 'type_operation' => $type, 'libelle' => 'N3', 'montant_max' => 100]);
            SeuilAutorisation::query()->create(['niveau' => 2, 'type_operation' => $type, 'libelle' => 'N2', 'montant_max' => 1000]);
        }
    }

    /** @return array<string, array{string, int, list<string>, list<string>}> */
    public static function roles(): array
    {
        return [
            'magasinier' => ['LOG', 3, ['/magasin/create', '/inventaires', '/emplacements', '/ventes', '/requisitions'], ['/cultures/create', '/loges', '/patrouilles', '/admin/organisation']],
            'vendeur' => ['COM', 3, ['/ventes', '/clients', '/requisitions'], ['/taux-change', '/magasin/create', '/inventaires']],
            'chef cultures' => ['AGR', 3, ['/cultures/create', '/plans/create'], ['/animaux/create', '/ventes', '/magasin/create']],
            'chef élevage' => ['BTA', 3, ['/animaux/create', '/loges'], ['/cultures/create', '/ventes']],
            'gardien' => ['SEC', 4, ['/patrouilles', '/main-courante', '/requisitions'], ['/postes-controle/create', '/ventes']],
            'ouvrier magasin' => ['LOG', 4, ['/requisitions/create', '/magasin'], ['/magasin/create', '/ventes', '/inventaires']],
            'responsable' => ['RH', 2, ['/ventes', '/magasin/create', '/animaux/create', '/taux-change'], ['/admin/organisation']],
        ];
    }

    /**
     * @param  list<string>  $ouverts
     * @param  list<string>  $fermes
     */
    #[DataProvider('roles')]
    public function test_each_role_opens_only_its_own_modules(string $departement, int $niveau, array $ouverts, array $fermes): void
    {
        $this->actingAs(User::factory()->duDepartement($departement, $niveau)->create());

        foreach ($ouverts as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
        foreach ($fermes as $url) {
            $this->assertSame(403, $this->get($url)->status(), $url);
        }
    }

    public function test_a_team_leader_acts_only_on_their_site_but_an_office_member_acts_everywhere(): void
    {
        [$k1, $k2, $siege] = [$this->site('K1'), $this->site('K2'), $this->site('SIEGE', 'bureau')];
        $droits = app(DroitsService::class);
        $chef = User::factory()->duDepartement('LOG')->create(['site_id' => $k1->id]);
        $bureau = User::factory()->duDepartement('LOG')->create(['site_id' => $siege->id]);

        $this->assertTrue($droits->peut($chef, 'magasin', $k1->id));
        $this->assertTrue($droits->peut($chef, 'magasin'));
        $this->assertFalse($droits->peut($chef, 'magasin', $k2->id));
        $this->assertTrue($droits->peut($bureau, 'magasin', $k2->id));
        $this->assertFalse($droits->peut(User::factory()->duDepartement('LOG', 1)->create(), 'droit_inconnu'));
    }

    public function test_a_record_of_another_site_cannot_be_changed_nor_moved_there(): void
    {
        [$k1, $k2] = [$this->site('K1'), $this->site('K2')];
        $kg = Unite::query()->firstOrCreate(['code' => 'kg'], ['nom' => 'kg', 'dimension' => 'masse', 'vers_base' => 1000, 'actif' => true]);
        $article = fn (string $code, Site $site): Article => Article::query()->create(['code' => $code, 'categorie' => 'ENG', 'libelle' => $code, 'unite_achat_id' => $kg->id, 'unite_usage_id' => $kg->id, 'site_id' => $site->id, 'actif' => true]);
        [$ici, $ailleurs] = [$article('A', $k1), $article('B', $k2)];
        $this->actingAs(User::factory()->duDepartement('LOG')->create(['site_id' => $k1->id]));
        $entree = ['quantite' => 5, 'unite_id' => $kg->id, 'motif' => 'Livraison'];

        $this->post("/magasin/{$ici->id}/entree", $entree)->assertRedirect()->assertSessionHasNoErrors();
        $this->post("/magasin/{$ailleurs->id}/entree", $entree)->assertForbidden();
        $this->put("/magasin/{$ici->id}", ['site_id' => $k2->id])->assertSessionHasErrors('site_id');
        $this->assertSame($k1->id, $ici->fresh()->site_id);
    }

    public function test_the_complete_requisition_circuit_works_without_any_admin(): void
    {
        $this->seuils();
        $kg = Unite::query()->firstOrCreate(['code' => 'kg'], ['nom' => 'kg', 'dimension' => 'masse', 'vers_base' => 1000, 'actif' => true]);
        $article = Article::query()->create(['code' => 'ENG-1', 'categorie' => 'ENG', 'libelle' => 'NPK', 'unite_achat_id' => $kg->id, 'unite_usage_id' => $kg->id, 'prix_unitaire' => 2, 'actif' => true]);
        app(MagasinService::class)->entree($article, 100, $kg, 'Stock initial', valeur: 200);
        $site = $this->site('K1');
        $ouvrier = User::factory()->duDepartement('AGR', 4)->create(['site_id' => $site->id]);
        $magasinier = User::factory()->duDepartement('LOG')->create();
        $chef = User::factory()->duDepartement('AGR')->create(['site_id' => $site->id]);

        $this->actingAs($ouvrier)->post('/requisitions', ['type' => 'STK', 'objet' => 'Engrais', 'article_id' => $article->id, 'quantite' => 10, 'unite_id' => $kg->id, 'justification' => 'Fumure'])->assertSessionHasNoErrors();
        $requisition = Requisition::query()->firstOrFail();
        $this->assertSame([$site->id, $ouvrier->departement_id, '20.00', 3], [$requisition->site_id, $requisition->departement_id, $requisition->valeur, $requisition->niveau_requis]);
        $this->post("/requisitions/{$requisition->id}/verify")->assertForbidden();

        $this->actingAs($magasinier)->get('/requisitions')->assertInertia(fn (Assert $page) => $page->where('requisitions.0.actions', ['verify', 'refuse']));
        $this->post("/requisitions/{$requisition->id}/verify")->assertSessionHasNoErrors();
        $this->actingAs($chef)->get('/requisitions')->assertInertia(fn (Assert $page) => $page->where('requisitions.0.actions', ['approve', 'refuse']));
        $this->post("/requisitions/{$requisition->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame($magasinier->departement_id, $requisition->fresh()->tacheService->departement_id);
        $this->post("/requisitions/{$requisition->id}/serve")->assertForbidden();
        $this->actingAs($magasinier)->post("/requisitions/{$requisition->id}/serve")->assertSessionHasNoErrors();

        $this->assertSame('servie', $requisition->fresh()->statut);
        $this->assertEquals(90, $article->fresh()->stockUsage());
    }

    public function test_a_worker_follows_only_their_own_requisitions_without_amounts(): void
    {
        $ouvrier = User::factory()->duDepartement('AGR', 4)->create();
        $this->requisition($ouvrier, ['objet' => 'La mienne']);
        $this->requisition(User::factory()->create());

        $this->actingAs($ouvrier)->get('/requisitions')->assertInertia(fn (Assert $page) => $page
            ->has('requisitions', 1)->where('requisitions.0.objet', 'La mienne')->where('requisitions.0.actions', [])
            ->missing('requisitions.0.valeur')->where('fkn.requisitionCount', 1));
    }

    public function test_approval_respects_the_thresholds_and_an_unknown_amount_goes_to_the_top(): void
    {
        $this->seuils();
        $demandeur = User::factory()->create();
        $chef = User::factory()->duDepartement('AGR')->create();
        $direction = User::factory()->duDepartement('DG', 1)->create();
        $grosse = $this->requisition($demandeur, ['valeur' => 500, 'statut' => 'verifiee']);
        $inconnue = $this->requisition($demandeur, ['valeur' => 0, 'statut' => 'verifiee']);

        foreach ([$grosse, $inconnue] as $requisition) {
            $this->actingAs($chef)->post("/requisitions/{$requisition->id}/approve")->assertSessionHasErrors('action');
        }
        $this->get('/requisitions')->assertInertia(fn (Assert $page) => $page->where('requisitions.0.actions', ['refuse']));
        $this->actingAs(User::factory()->duDepartement('AGR', 2)->create())->post("/requisitions/{$inconnue->id}/approve")->assertSessionHasErrors('action');
        $this->actingAs($direction)->post("/requisitions/{$inconnue->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approuvee', $inconnue->fresh()->statut);
    }

    public function test_a_team_leader_must_have_a_department(): void
    {
        $membre = ['name' => 'Chef', 'phone' => '0990000001', 'password' => 'Un-secret-de-test-1', 'password_confirmation' => 'Un-secret-de-test-1', 'is_admin' => false, 'niveau_hierarchie' => 3];
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->post('/admin/members', $membre)->assertSessionHasErrors('departement_id');
        $departement = Departement::query()->create(['code' => 'AGR', 'nom' => 'Agri', 'actif' => true]);
        $this->post('/admin/members', [...$membre, 'departement_id' => $departement->id])->assertSessionHasNoErrors();
    }
}
