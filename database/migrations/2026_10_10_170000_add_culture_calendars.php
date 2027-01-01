<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cultures', function (Blueprint $table): void {
            $table->json('calendrier')->nullable();
            $table->unsignedSmallInteger('calendrier_jours')->nullable();
            $table->text('calendrier_note')->nullable();
            $table->json('calendrier_sources')->nullable();
            $table->unsignedInteger('calendrier_version')->default(0);
            $table->timestamp('calendrier_valide_le')->nullable();
            $table->foreignId('calendrier_valide_par_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('taches', function (Blueprint $table): void {
            $table->string('culture_plan_key', 64)->nullable();
            $table->unsignedInteger('culture_plan_version')->nullable();
            $table->unique(['plantation_id', 'culture_plan_key', 'date_due'], 'taches_culture_occurrence_unique');
        });

        $contents = file_get_contents(resource_path('data/culture-calendars.json'));
        if ($contents === false) {
            throw new RuntimeException('Catalogue des calendriers culturaux introuvable.');
        }
        $catalogue = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        foreach ($catalogue as $code => $plan) {
            DB::table('cultures')->where('code', $code)->whereNull('calendrier')->update([
                'calendrier' => json_encode($plan['lignes'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'calendrier_jours' => $plan['duree'],
                'calendrier_note' => $plan['note'],
                'calendrier_sources' => json_encode($plan['sources'], JSON_THROW_ON_ERROR),
                'calendrier_version' => 1,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('taches', function (Blueprint $table): void {
            $table->dropUnique('taches_culture_occurrence_unique');
            $table->dropColumn(['culture_plan_key', 'culture_plan_version']);
        });
        Schema::table('cultures', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('calendrier_valide_par_id');
            $table->dropColumn(['calendrier', 'calendrier_jours', 'calendrier_note', 'calendrier_sources', 'calendrier_version', 'calendrier_valide_le']);
        });
    }
};
