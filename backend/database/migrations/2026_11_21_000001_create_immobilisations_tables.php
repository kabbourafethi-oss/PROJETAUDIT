<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Immobilisations : familles (modèles du cabinet et familles du dossier), fiches, dotations comptabilisées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modeles_familles_immobilisation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('compte_immobilisation', 10);
            $table->string('compte_amortissement', 10);
            $table->string('compte_dotation', 10);
            $table->unsignedTinyInteger('duree_annees');
            $table->string('methode', 12)->default('lineaire');
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('familles_immobilisation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->foreignId('compte_immobilisation_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->foreignId('compte_amortissement_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->foreignId('compte_dotation_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->unsignedTinyInteger('duree_annees');
            $table->string('methode', 12)->default('lineaire');
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('immobilisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('famille_id')->constrained('familles_immobilisation')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('libelle');
            $table->date('date_acquisition');
            $table->date('date_mise_en_service');
            $table->decimal('valeur_origine', 15, 3);
            $table->string('methode', 12);                 // lineaire, degressif
            $table->unsignedTinyInteger('duree_annees');
            $table->string('fournisseur')->nullable();
            $table->string('reference_facture', 50)->nullable();
            $table->date('date_cession')->nullable();
            $table->decimal('prix_cession', 15, 3)->nullable();
            $table->foreignId('ecriture_cession_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'code']);
        });

        // Dotation comptabilisée pour une immobilisation dans un exercice (cumul possible : mensuel)
        Schema::create('dotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('immobilisation_id')->constrained('immobilisations')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->cascadeOnDelete();
            $table->foreignId('ecriture_id')->constrained('ecritures')->cascadeOnDelete();   // supprimer le brouillard annule la dotation
            $table->date('jusqu_au');
            $table->decimal('montant', 15, 3);
            $table->string('nature', 12)->default('dotation');                                // dotation, cession
            $table->timestamps();
            $table->index(['immobilisation_id', 'exercice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dotations');
        Schema::dropIfExists('immobilisations');
        Schema::dropIfExists('familles_immobilisation');
        Schema::dropIfExists('modeles_familles_immobilisation');
    }
};
