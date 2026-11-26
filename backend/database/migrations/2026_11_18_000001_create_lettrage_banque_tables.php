<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lettrage des comptes de tiers, relevés bancaires, règles d'affectation et rapprochement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lettrages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('plan_comptable')->cascadeOnDelete();
            $table->string('code', 6);
            $table->string('type', 10);                       // total, partiel
            $table->decimal('ecart', 15, 3)->default(0);       // solde restant d'un lettrage partiel
            $table->string('origine', 10)->default('manuel');  // manuel, auto
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['compte_id', 'code']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->foreign('lettrage_id')->references('id')->on('lettrages')->nullOnDelete();
        });

        // Formats de relevés (paramétrage du cabinet, par banque)
        Schema::create('formats_releves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('banque')->nullable();
            $table->string('separateur', 1)->nullable();      // CSV : « ; » ou « , » (auto si null)
            $table->unsignedTinyInteger('ligne_entete')->default(1);
            $table->string('format_date', 20)->default('d/m/Y');
            $table->json('mapping');                           // champ → nom de colonne
            $table->boolean('montant_signe')->default(false);  // une seule colonne montant (+ entrée / − sortie)
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('comptes_bancaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('libelle');
            $table->string('banque');
            $table->string('rib', 20)->nullable();
            $table->foreignId('compte_id')->constrained('plan_comptable')->restrictOnDelete();
            $table->foreignId('journal_id')->constrained('journaux')->restrictOnDelete();
            $table->foreignId('format_releve_id')->nullable()->constrained('formats_releves')->nullOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('regles_affectation', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('nom');
            $table->string('motif');
            $table->string('mode', 10)->default('contient');  // contient, commence, regex
            $table->string('sens', 10)->default('tous');      // entree, sortie, tous
            $table->foreignId('compte_id')->constrained('plan_comptable')->cascadeOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->nullOnDelete();
            $table->string('libelle')->nullable();
            $table->unsignedSmallInteger('priorite')->default(100);
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        Schema::create('releves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('compte_bancaire_id')->constrained('comptes_bancaires')->cascadeOnDelete();
            $table->string('fichier_nom');
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->decimal('solde_final', 15, 3)->nullable();
            $table->unsignedInteger('nb_lignes')->default(0);
            $table->unsignedInteger('nb_doublons')->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lignes_releve', function (Blueprint $table) {
            $table->id();
            $table->foreignId('releve_id')->constrained('releves')->cascadeOnDelete();
            $table->foreignId('compte_bancaire_id')->constrained('comptes_bancaires')->cascadeOnDelete();
            $table->date('date');
            $table->string('libelle');
            $table->string('reference', 50)->nullable();
            $table->decimal('debit', 15, 3)->default(0);       // sortie d'argent (débit du relevé)
            $table->decimal('credit', 15, 3)->default(0);      // entrée d'argent (crédit du relevé)
            $table->decimal('solde', 15, 3)->nullable();
            $table->string('empreinte', 64);                   // détection des doublons
            $table->string('statut', 20)->default('a_traiter'); // a_traiter, rapprochee, ignoree
            $table->foreignId('regle_id')->nullable()->constrained('regles_affectation')->nullOnDelete();
            $table->foreignId('compte_id')->nullable()->constrained('plan_comptable')->nullOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->nullOnDelete();
            $table->string('libelle_ecriture')->nullable();
            $table->foreignId('ligne_ecriture_id')->nullable()->constrained('lignes_ecriture')->nullOnDelete();
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->timestamps();

            $table->unique(['compte_bancaire_id', 'empreinte']);
            $table->index(['compte_bancaire_id', 'statut', 'date']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->foreign('rapprochement_id')->references('id')->on('lignes_releve')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->dropForeign(['rapprochement_id']);
            $table->dropForeign(['lettrage_id']);
        });
        Schema::dropIfExists('lignes_releve');
        Schema::dropIfExists('releves');
        Schema::dropIfExists('regles_affectation');
        Schema::dropIfExists('comptes_bancaires');
        Schema::dropIfExists('formats_releves');
        Schema::dropIfExists('lettrages');
    }
};
