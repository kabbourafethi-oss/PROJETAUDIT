<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modèles de configuration du cabinet : copiés dans chaque nouveau dossier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modeles_comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('numero', 10);
            $table->string('libelle');
            $table->unsignedTinyInteger('classe');
            $table->string('type', 20)->default('general');
            $table->boolean('lettrable')->default(false);
            $table->boolean('collectif')->default(false);
            $table->string('sens', 6)->nullable();
            $table->timestamps();
            $table->unique(['cabinet_id', 'numero']);
        });

        Schema::create('modeles_familles_journaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('modeles_journaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('libelle');
            $table->string('type', 20);
            $table->string('famille_code', 10)->nullable();
            $table->string('contrepartie_numero', 10)->nullable();
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modeles_journaux');
        Schema::dropIfExists('modeles_familles_journaux');
        Schema::dropIfExists('modeles_comptes');
    }
};
