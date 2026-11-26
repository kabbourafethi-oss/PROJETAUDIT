<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8b — Paie : congés et absences, pointage mensuel, conventions collectives et grilles,
 * modèle d'intégration comptable et suivi des intégrations par mois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parametres_paie', function (Blueprint $table) {
            $table->decimal('jours_conge_mois', 4, 2)->default(1)->after('heures_mensuelles');  // jours acquis par mois travaillé
            $table->unsignedTinyInteger('jours_semaine')->default(6)->after('jours_conge_mois'); // 6 : dimanche chômé ; 5 : samedi aussi
        });

        Schema::create('conventions_collectives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        // Salaire de base minimal par catégorie / échelon, daté (augmentations négociées).
        Schema::create('grilles_salaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('convention_id')->constrained('conventions_collectives')->cascadeOnDelete();
            $table->string('categorie', 20);
            $table->string('echelon', 20);
            $table->decimal('salaire_base', 15, 3);
            $table->date('effet_debut');
            $table->timestamps();
            $table->index(['convention_id', 'categorie', 'echelon']);
        });

        Schema::table('salaries', function (Blueprint $table) {
            $table->foreignId('convention_id')->nullable()->after('type_contrat')->constrained('conventions_collectives')->nullOnDelete();
            $table->string('categorie', 20)->nullable()->after('convention_id');
            $table->string('echelon', 20)->nullable()->after('categorie');
        });

        // Congés et absences (les absences non payées alimentent la retenue du bulletin).
        Schema::create('conges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('salarie_id')->constrained('salaries')->cascadeOnDelete();
            $table->string('nature', 20);              // conge_paye, maladie, absence_payee, absence_non_payee, sans_solde
            $table->date('date_debut');
            $table->date('date_fin');
            $table->decimal('jours', 5, 1);
            $table->string('statut', 12)->default('valide');  // demande | valide | refuse
            $table->string('commentaire')->nullable();
            $table->timestamps();
            $table->index(['salarie_id', 'date_debut']);
        });

        // Pointage mensuel (heures) : alimente les éléments variables du bulletin.
        Schema::create('pointages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('salarie_id')->constrained('salaries')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->decimal('heures_normales', 7, 2)->default(0);
            $table->decimal('hs_125', 7, 2)->default(0);
            $table->decimal('hs_175', 7, 2)->default(0);
            $table->timestamps();
            $table->unique(['salarie_id', 'annee', 'mois']);
        });

        // Modèle d'intégration comptable : pour chaque rubrique (ou le net), compte débité et/ou crédité.
        Schema::create('integration_paie_lignes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('source', 20);              // code de rubrique, ou « NET » (net à payer)
            $table->string('compte_debit', 10)->nullable();
            $table->string('compte_credit', 10)->nullable();
            $table->string('libelle')->nullable();
            $table->timestamps();
            $table->unique(['entreprise_id', 'source']);
        });

        Schema::create('integrations_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->timestamps();
            $table->unique(['entreprise_id', 'annee', 'mois']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrations_paie');
        Schema::dropIfExists('integration_paie_lignes');
        Schema::dropIfExists('pointages');
        Schema::dropIfExists('conges');
        Schema::table('salaries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('convention_id');
            $table->dropColumn(['categorie', 'echelon']);
        });
        Schema::dropIfExists('grilles_salaires');
        Schema::dropIfExists('conventions_collectives');
        Schema::table('parametres_paie', fn (Blueprint $table) => $table->dropColumn(['jours_conge_mois', 'jours_semaine']));
    }
};
