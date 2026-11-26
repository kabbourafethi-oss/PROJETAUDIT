<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9a — Déclaration mensuelle (DM) : retenues à la source, TVA, taxes.
 *
 * Modèle repris de Kompta :
 *  - une RUBRIQUE DM correspond à une ligne du formulaire (code, code rapport) ; son montant vient
 *    des comptes (mouvements du mois), de la paie (bulletins validés) ou d'une saisie ; son assiette
 *    est saisie, déduite du montant et du taux, ou reprise de la paie ;
 *  - chaque ligne d'écriture des comptes DM du mois est rattachée à une rubrique (« Suivi DM ») :
 *    affectation explicite, sinon taux de taxe de la ligne, sinon rubrique par défaut du compte ;
 *  - la DM d'un mois (principale, puis rectificatives) passe de brouillon à clôturée, ou est ignorée ;
 *    un mois ne se clôture que si les précédents de l'année sont clôturés ou ignorés.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rubriques_dm', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('section', 10);                 // retenue | tva | taxe
            $table->string('code_rapport', 10)->nullable();
            $table->unsignedSmallInteger('ordre')->default(100);
            $table->string('type_montant', 10);            // compte | paie | fixe
            $table->string('type_assiette', 15);           // fixe | retenue_taux | paie | aucune
            $table->json('comptes')->nullable();           // numéros (ou préfixes) de comptes
            $table->string('sens', 6)->default('credit');  // credit : crédit − débit ; debit : débit − crédit
            $table->smallInteger('signe')->default(1);     // TVA : +1 collectée, −1 déductible
            $table->decimal('taux', 7, 4)->nullable();     // %
            $table->string('taux_taxe_code', 20)->nullable();
            $table->string('source_paie', 20)->nullable(); // code de rubrique de paie (IRPP, CSS, TFP…)
            $table->boolean('par_defaut')->default(false); // rubrique des lignes non affectées de ses comptes
            $table->date('effet_fin')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('declarations_mensuelles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->string('type', 12)->default('principale');  // principale | rectificative
            $table->unsignedTinyInteger('version')->default(0);   // 0 = principale, 1.. = rectificatives
            $table->string('statut', 10)->default('brouillon');   // brouillon | cloturee | ignoree
            $table->decimal('total_retenues', 15, 3)->default(0);
            $table->decimal('tva_due', 15, 3)->default(0);
            $table->decimal('credit_tva_anterieur', 15, 3)->default(0);
            $table->decimal('credit_tva_reporte', 15, 3)->default(0);
            $table->decimal('total_taxes', 15, 3)->default(0);
            $table->decimal('total_a_payer', 15, 3)->default(0);
            $table->unsignedInteger('lignes_brouillard')->default(0);  // écritures non validées du mois (avertissement)
            $table->unsignedInteger('lignes_non_affectees')->default(0);
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->timestamp('cloturee_le')->nullable();
            $table->date('deposee_le')->nullable();
            $table->string('reference_depot', 50)->nullable();
            $table->timestamps();
            $table->unique(['entreprise_id', 'annee', 'mois', 'version']);
        });

        Schema::create('lignes_declaration_mensuelle', function (Blueprint $table) {
            $table->id();
            $table->foreignId('declaration_id')->constrained('declarations_mensuelles')->cascadeOnDelete();
            $table->foreignId('rubrique_dm_id')->nullable()->constrained('rubriques_dm')->nullOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('section', 10);
            $table->string('code_rapport', 10)->nullable();
            $table->decimal('assiette', 15, 3)->default(0);
            $table->decimal('taux', 7, 4)->nullable();
            $table->decimal('montant', 15, 3)->default(0);
            $table->boolean('saisie')->default(false);      // montant ou assiette saisis à la main
        });

        // Rattachement explicite d'une ligne d'écriture à une rubrique DM (Suivi DM)
        Schema::create('affectations_dm', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('ligne_ecriture_id')->unique()->constrained('lignes_ecriture')->cascadeOnDelete();
            $table->foreignId('rubrique_dm_id')->nullable()->constrained('rubriques_dm')->cascadeOnDelete(); // null = exclue de la DM
            $table->timestamps();
        });

        Schema::create('parametres_dm', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->unique()->constrained('entreprises')->cascadeOnDelete();
            $table->string('journal_code', 10)->default('OD');
            $table->string('compte_paiement', 10)->default('532');
            $table->string('compte_credit_tva', 10)->default('43668');
            $table->unsignedTinyInteger('jour_echeance')->default(28);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres_dm');
        Schema::dropIfExists('affectations_dm');
        Schema::dropIfExists('lignes_declaration_mensuelle');
        Schema::dropIfExists('declarations_mensuelles');
        Schema::dropIfExists('rubriques_dm');
    }
};
