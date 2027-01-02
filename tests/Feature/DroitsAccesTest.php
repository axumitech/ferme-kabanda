<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Article;
use App\Models\Culture;
use App\Models\Plantation;
use App\Models\Unite;
use App\Models\User;
use App\Services\MagasinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DroitsAccesTest extends TestCase
{
    use RefreshDatabase;

    private const MODULES = ['parcelles', 'plantations', 'cultures', 'matieres-actives', 'postes-controle', 'plan-imports', 'plans', 'documents-reference', 'magasin', 'animaux', 'loges', 'inventaires', 'emplacements', 'ventes', 'clients', 'taux-change', 'requisitions', 'patrouilles', 'main-courante'];

    /** Soins quotidiens : ouverts à toute l'équipe. */
    private const OUVERTES = ['animaux.weigh', 'animaux.treat', 'animaux.observe'];

    /** Contrôlées dans leur contrôleur : réservées aux admins. */
    private const ADMIN = ['cultures.calendar.update', 'cultures.calendar.import', 'cultures.calendar.validate'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function utilisateur(int $niveau, bool $admin = false): User
    {
        return User::factory()->create(['niveau_hierarchie' => $niveau, 'is_admin' => $admin, 'actif' => true]);
    }

    private function article(): Article
    {
        $kg = Unite::query()->firstOrCreate(['code' => 'kg'], ['nom' => 'kilogramme', 'dimension' => 'masse', 'vers_base' => 1000, 'actif' => true]);
        $article = Article::query()->create(['code' => 'ENG-1', 'categorie' => 'ENG', 'libelle' => 'NPK', 'unite_achat_id' => $kg->id, 'unite_usage_id' => $kg->id, 'quantite_base' => 0, 'prix_unitaire' => 9, 'centre_cout' => 'BTA', 'actif' => true]);
        app(MagasinService::class)->entree($article, 100, $kg, 'Stock initial', valeur: 900);

        return $article->refresh();
    }

    public function test_every_write_route_of_the_managed_modules_is_protected(): void
    {
        $controlees = 0;
        foreach (Route::getRoutes() as $route) {
            $nom = (string) $route->getName();
            $module = explode('.', $nom)[0];
            if (! in_array($module, self::MODULES, true) || $route->methods()[0] === 'GET' || in_array($nom, [...self::OUVERTES, ...self::ADMIN], true)) {
                continue;
            }
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m): bool => is_string($m) && str_starts_with($m, 'droit:')), $nom);
            $controlees++;
        }
        $this->assertGreaterThan(45, $controlees);
    }

    public function test_a_worker_cannot_change_managed_data(): void
    {
        $article = $this->article();
        $culture = Culture::query()->create(['code' => 'T', 'nom' => 'Tomate', 'unite_travail' => 'm2', 'unite_recolte' => 'kg', 'actif' => true]);
        $plantation = Plantation::query()->create(['reference' => 'PLT-1', 'culture_id' => $culture->id, 'lieu' => 'A', 'j0' => today(), 'statut' => 'active']);
        $animal = Animal::query()->create(['code' => 'P-1', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 1, 'statut' => 'present']);
        $this->actingAs($this->utilisateur(4));

        $this->post("/magasin/{$article->id}/sortie", ['quantite' => 50, 'unite_id' => $article->unite_usage_id, 'motif' => 'x'])->assertForbidden();
        $this->put("/cultures/{$culture->id}", ['nom' => 'Autre'])->assertForbidden();
        $this->post("/plantations/{$plantation->id}/terminer", ['motif' => 'x'])->assertForbidden();
        $this->post("/animaux/{$animal->id}/sortir", ['motif' => 'TRANSFERT'])->assertForbidden();

        $this->assertEquals(100, $article->fresh()->stockUsage());
        $this->assertSame('Tomate', $culture->fresh()->nom);
        $this->assertSame('active', $plantation->fresh()->statut);
        $this->assertSame('present', $animal->fresh()->statut);
    }

    public function test_supervisors_and_admins_can_write(): void
    {
        $article = $this->article();
        $sortie = ['quantite' => 10, 'unite_id' => $article->unite_usage_id, 'motif' => 'Distribution'];

        $this->actingAs(User::factory()->duDepartement('LOG')->create())->post("/magasin/{$article->id}/sortie", $sortie)->assertRedirect();
        $this->actingAs($this->utilisateur(4, admin: true))->post("/magasin/{$article->id}/sortie", $sortie)->assertRedirect();
        $this->assertEquals(80, $article->fresh()->stockUsage());
    }

    public function test_only_an_admin_can_use_the_legacy_stock_synchronisation(): void
    {
        $article = $this->article();
        $payload = ['items' => [['cat' => 'ENG', 'lib' => 'NPK', 'unite' => 'kg', 'qte' => 1, 'code' => 'ENG-1']]];

        $this->actingAs($this->utilisateur(3))->putJson('/inventory/items', $payload)->assertForbidden();
        $this->assertEquals(100, $article->fresh()->stockUsage());
        $this->actingAs($this->utilisateur(1, admin: true))->putJson('/inventory/items', $payload)->assertOk();
    }

    public function test_store_prices_are_hidden_from_workers(): void
    {
        $article = $this->article();

        $this->actingAs($this->utilisateur(4))->get('/magasin')->assertInertia(fn (Assert $page) => $page
            ->where('auth.droits', ['requisitions.demander'])->where('articles.0.prix_unitaire', null)->where('articles.0.valeur_stock', null));
        $this->get("/magasin/{$article->id}")->assertInertia(fn (Assert $page) => $page
            ->where('article.prix_unitaire', null)->where('article.centre_cout', null)->missing('mouvements.0.valeur'));
        $this->actingAs($this->utilisateur(3))->get('/magasin')->assertInertia(fn (Assert $page) => $page
            ->where('articles.0.prix_unitaire', '9.0000'));
    }

    public function test_harvest_amounts_are_hidden_from_workers(): void
    {
        $culture = Culture::query()->create(['code' => 'T', 'nom' => 'Tomate', 'unite_travail' => 'm2', 'unite_recolte' => 'kg', 'actif' => true]);
        $plantation = Plantation::query()->create(['reference' => 'PLT-1', 'culture_id' => $culture->id, 'lieu' => 'A', 'j0' => today(), 'statut' => 'recoltee']);
        $plantation->recoltes()->create(['date' => today(), 'quantite' => 5, 'unite' => 'kg', 'canal_commercial' => 'Marché', 'valeur' => 40, 'user_nom' => 'Test']);

        $this->actingAs($this->utilisateur(4))->get("/plantations/{$plantation->id}")
            ->assertInertia(fn (Assert $page) => $page->has('plantation.recoltes', 1)->missing('plantation.recoltes.0.valeur'));
        $this->actingAs($this->utilisateur(3))->get("/plantations/{$plantation->id}")
            ->assertInertia(fn (Assert $page) => $page->has('plantation.recoltes.0.valeur'));
    }

    public function test_workers_keep_reading_shared_registers_and_daily_animal_care(): void
    {
        $animal = Animal::query()->create(['code' => 'P-1', 'espece' => 'porc', 'categorie' => 'Porc', 'effectif' => 1, 'statut' => 'present']);
        $this->actingAs($this->utilisateur(4));

        foreach (['/terrain', '/plantations', '/cultures', '/animaux', '/magasin', "/animaux/{$animal->id}", '/terrain/carnet', '/journee'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post("/animaux/{$animal->id}/peser", ['poids' => 50, 'date' => today()->toDateString()])->assertRedirect();
        $this->assertEquals(50, (float) $animal->fresh()->poids);
    }

    public function test_a_deactivated_account_loses_its_open_session(): void
    {
        $user = $this->utilisateur(4);
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['actif' => false]);
        $this->get('/dashboard')->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_a_deactivated_account_cannot_synchronise_the_field_notebook(): void
    {
        $user = $this->utilisateur(4);
        $this->actingAs($user);
        $user->update(['actif' => false]);

        $this->postJson('/terrain/api/synchroniser', ['enregistrements' => []])->assertUnauthorized();
        $this->assertFalse(Auth::check());
    }
}
