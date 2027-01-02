<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Compte administrateur d'essai, pour un poste de développement uniquement :
 * php artisan db:seed --class=CompteTestSeeder
 * Volontairement absent de DatabaseSeeder.
 */
class CompteTestSeeder extends Seeder
{
    public const EMAIL = 'admin@ferme.test';

    public const MOT_DE_PASSE = 'ferme-essai-2027';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Le compte de test est réservé au poste de développement.');
        }

        User::query()->updateOrCreate(['email' => self::EMAIL], [
            'name' => 'Admin de test',
            'password' => Hash::make(self::MOT_DE_PASSE),
            'email_verified_at' => now(),
            'is_admin' => true,
            'niveau_hierarchie' => 1,
            'actif' => true,
        ]);
    }
}
