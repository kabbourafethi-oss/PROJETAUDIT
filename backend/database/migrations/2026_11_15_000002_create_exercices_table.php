<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exercices comptables d'une entreprise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 20)->default('ouvert');
            $table->foreignId('exercice_precedent_id')->nullable()->constrained('exercices')->nullOnDelete();
            $table->timestamps();

            $table->unique(['entreprise_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exercices');
    }
};
