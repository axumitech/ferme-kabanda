<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\CompteTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_can_authenticate_with_their_phone_number(): void
    {
        $user = User::factory()->create(['phone' => '243812345678']);

        $response = $this->post(route('login.store'), [
            'email' => '+243 812 345 678',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_login_errors_are_readable_in_french(): void
    {
        $user = User::factory()->create();
        $this->freezeTime();
        $envoyer = fn () => $this->from(route('login'))->withHeader('X-Inertia', 'true')
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'faux']);

        $envoyer()->assertRedirect(route('login'))->assertSessionHasErrors(['email' => 'E-mail, téléphone ou mot de passe incorrect.']);

        RateLimiter::increment(md5('login'.$user->email.'|127.0.0.1'), amount: 5);
        $envoyer()->assertRedirect(route('login'))->assertSessionHasErrors(['email' => 'Trop de tentatives de connexion. Réessayez dans 60 secondes.']);

        $this->post(route('login.store'), ['email' => '', 'password' => ''])->assertSessionHasErrors(['password' => 'Le champ mot de passe est obligatoire.']);
    }

    public function test_every_framework_message_has_a_french_translation(): void
    {
        foreach (['auth', 'passwords', 'pagination', 'validation'] as $fichier) {
            $anglais = Arr::dot(Arr::except(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$fichier}.php"), ['custom', 'attributes']));
            $francais = Arr::dot(require lang_path("fr/{$fichier}.php"));
            $this->assertSame([], array_keys(array_diff_key($anglais, $francais)), $fichier);
        }
    }

    public function test_the_local_test_account_can_sign_in(): void
    {
        $this->seed(CompteTestSeeder::class);

        $this->post(route('login.store'), ['email' => CompteTestSeeder::EMAIL, 'password' => CompteTestSeeder::MOT_DE_PASSE]);
        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->is_admin);
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }
}
