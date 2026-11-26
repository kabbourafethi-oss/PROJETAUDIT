<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiels comptables par dossier (plan comptable, journaux, tiers) et taux de taxes du cabinet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_comptable', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('numero', 10);
            $table->string('libelle');
            $table->unsignedTinyInteger('classe');
            $table->string('type', 20)->default('general');
            $table->boolean('lettrable')->default(false);
            $table->boolean('collectif')->default(false);
            $table->string('sens', 6)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'numero']);
        });

        Schema::create('familles_journaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('journaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('famille_id')->nullable()->constrained('familles_journaux')->nullOnDelete();
            $table->string('code', 10);
            $table->string('libelle');
            $table->string('type', 20);
            $table->foreignId('contrepartie_id')->nullable()->constrained('plan_comptable')->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('code', 20);
            $table->string('nom');
            $table->string('matricule_fiscal', 20)->nullable();
            $table->foreignId('compte_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->string('adresse')->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email')->nullable();
            $table->unsignedSmallInteger('delai_paiement_jours')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'code']);
        });

        // Aucun taux n'est codé en dur : tout passe par cette table, avec période de validité.
        Schema::create('taux_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('type', 30);
            $table->decimal('taux', 8, 4)->nullable();          // en %, ex. 19.0000
            $table->decimal('montant_fixe', 15, 3)->nullable(); // ex. timbre fiscal
            $table->string('compte_numero', 10)->nullable();    // résolu dans le plan du dossier
            $table->date('effet_debut');
            $table->date('effet_fin')->nullable();
            $table->timestamps();
            $table->index(['cabinet_id', 'code', 'effet_debut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taux_taxes');
        Schema::dropIfExists('tiers');
        Schema::dropIfExists('journaux');
        Schema::dropIfExists('familles_journaux');
        Schema::dropIfExists('plan_comptable');
    }
};
