<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vente_lignes', function (Blueprint $table): void {
            $table->unsignedInteger('tetes')->nullable()->after('animal_id');
        });

        // Une ligne portant sur un lot reste vide : le nombre de têtes vendues
        // n'a jamais été saisi et ne se devine pas.
        DB::table('vente_lignes')
            ->whereIn('animal_id', DB::table('animaux')->where('effectif', 1)->select('id'))
            ->update(['tetes' => 1]);
    }

    public function down(): void
    {
        Schema::table('vente_lignes', fn (Blueprint $table) => $table->dropColumn('tetes'));
    }
};
