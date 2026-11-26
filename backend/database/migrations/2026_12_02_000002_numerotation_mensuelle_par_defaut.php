<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comme Kompta, le « Mvt » d'une pièce est son rang dans le journal pour le mois (1-1, 1-2… puis 2-1
 * en février) : la numérotation mensuelle devient la valeur par défaut des journaux. La numérotation
 * d'un journal qui contient déjà des écritures est figée : seuls les journaux encore vides basculent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journaux', function (Blueprint $table) {
            $table->string('numerotation', 10)->default('mensuelle')->change();
        });
        DB::table('journaux')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecritures')->whereColumn('ecritures.journal_id', 'journaux.id'))
            ->update(['numerotation' => 'mensuelle']);
    }

    public function down(): void
    {
        Schema::table('journaux', function (Blueprint $table) {
            $table->string('numerotation', 10)->default('annuelle')->change();
        });
    }
};
