<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Écritures comptables (en-tête + lignes), modèles d'écriture et journal des imports.
 * Montants en DECIMAL(15,3) : jamais de float.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecritures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->restrictOnDelete();
            $table->foreignId('journal_id')->constrained('journaux')->restrictOnDelete();
            $table->unsignedInteger('numero_piece');
            $table->date('date');
            $table->string('libelle');
            $table->string('reference', 50)->nullable();
            $table->string('statut', 20)->default('brouillard');
            $table->string('source', 20)->default('manuelle');
            $table->unsignedBigInteger('document_id')->nullable();           // FK ajoutée en phase 10
            $table->foreignId('contrepassation_de_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->foreignId('import_id')->nullable();                       // FK plus bas
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'exercice_id', 'numero_piece']);
            $table->index(['entreprise_id', 'exercice_id', 'date']);
            $table->index(['entreprise_id', 'statut']);
        });

        Schema::create('lignes_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ecriture_id')->constrained('ecritures')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->foreignId('compte_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->restrictOnDelete();
            $table->string('libelle')->nullable();
            $table->decimal('debit', 15, 3)->default(0);
            $table->decimal('credit', 15, 3)->default(0);
            $table->date('echeance')->nullable();
            $table->foreignId('taux_taxe_id')->nullable()->constrained('taux_taxes')->nullOnDelete();
            $table->unsignedBigInteger('lettrage_id')->nullable();          // phase 4
            $table->unsignedBigInteger('rapprochement_id')->nullable();     // phase 4
            $table->json('analytique')->nullable();

            $table->index(['compte_id', 'lettrage_id']);
            $table->index(['tiers_id']);
        });

        Schema::create('modeles_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->foreignId('journal_id')->nullable()->constrained('journaux')->nullOnDelete();
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('lignes_modele_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modele_ecriture_id')->constrained('modeles_ecriture')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->foreignId('compte_id')->nullable()->constrained('plan_comptable')->nullOnDelete();
            $table->string('sens', 6);
            $table->string('formule', 10);                // ttc, net, ht, tva, fodec, timbre, rs
            $table->string('taux_taxe_code', 20)->nullable();
            $table->string('libelle')->nullable();
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('fichier_nom');
            $table->string('fichier_chemin');
            $table->json('mapping');
            $table->string('statut', 20);                 // analyse, pret, en_cours, termine, echec
            $table->unsignedInteger('nb_lignes')->default(0);
            $table->unsignedInteger('nb_erreurs')->default(0);
            $table->unsignedInteger('nb_ecritures')->default(0);
            $table->json('rapport')->nullable();
            $table->timestamps();
        });

        Schema::table('ecritures', function (Blueprint $table) {
            $table->foreign('import_id')->references('id')->on('imports')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ecritures', fn (Blueprint $table) => $table->dropForeign(['import_id']));
        Schema::dropIfExists('imports');
        Schema::dropIfExists('lignes_modele_ecriture');
        Schema::dropIfExists('modeles_ecriture');
        Schema::dropIfExists('lignes_ecriture');
        Schema::dropIfExists('ecritures');
    }
};
