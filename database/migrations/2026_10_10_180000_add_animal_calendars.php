<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('animal_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 48)->unique();
            $table->string('nom');
            $table->string('espece', 16);
            $table->string('categorie', 80);
            $table->string('debut_reference', 180);
            $table->boolean('actif')->default(true);
            $table->json('calendrier')->nullable();
            $table->unsignedSmallInteger('calendrier_jours')->nullable();
            $table->text('calendrier_note')->nullable();
            $table->json('calendrier_sources')->nullable();
            $table->unsignedInteger('calendrier_version')->default(0);
            $table->timestamp('calendrier_valide_le')->nullable();
            $table->foreignId('calendrier_valide_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('animaux', function (Blueprint $table): void {
            $table->foreignId('animal_plan_id')->nullable()->constrained('animal_plans')->nullOnDelete();
            $table->date('plan_debut')->nullable();
            $table->unsignedInteger('animal_plan_cycle')->default(1);
        });
        Schema::table('taches', function (Blueprint $table): void {
            $table->foreignId('animal_id')->nullable()->constrained('animaux')->nullOnDelete();
            $table->string('animal_plan_key', 64)->nullable();
            $table->unsignedInteger('animal_plan_version')->nullable();
            $table->unsignedInteger('animal_plan_cycle')->nullable();
            $table->unique(['animal_id', 'animal_plan_cycle', 'animal_plan_key', 'date_due'], 'taches_animal_occurrence_unique');
        });
        $contents = file_get_contents(resource_path('data/animal-calendars.json'));
        if ($contents === false) {
            throw new RuntimeException('Catalogue des calendriers animaux introuvable.');
        }
        $catalogue = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        foreach ($catalogue as $code => $plan) {
            DB::table('animal_plans')->insert([
                'code' => $code, 'nom' => $plan['nom'], 'espece' => $plan['espece'],
                'categorie' => $plan['categorie'], 'debut_reference' => $plan['debut_reference'],
                'calendrier' => json_encode($plan['lignes'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'calendrier_jours' => $plan['duree'], 'calendrier_note' => $plan['note'],
                'calendrier_sources' => json_encode($plan['sources'], JSON_THROW_ON_ERROR),
                'calendrier_version' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('taches', function (Blueprint $table): void {
            $table->dropUnique('taches_animal_occurrence_unique');
            $table->dropConstrainedForeignId('animal_id');
            $table->dropColumn(['animal_plan_key', 'animal_plan_version', 'animal_plan_cycle']);
        });
        Schema::table('animaux', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('animal_plan_id');
            $table->dropColumn(['plan_debut', 'animal_plan_cycle']);
        });
        Schema::dropIfExists('animal_plans');
    }
};
