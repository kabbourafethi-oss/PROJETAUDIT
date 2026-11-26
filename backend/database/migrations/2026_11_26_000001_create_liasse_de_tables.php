<?php

use App\Domains\Tax\Data\RubriquesDmParDefaut;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9b — Liasse fiscale et déclaration employeur.
 *
 * Liasse : lignes du dossier (codes F6001… de Kompta) calculées sur les comptes ou par formule ;
 * une liasse par exercice garde les valeurs SAISIES (lignes manuelles ou valeurs forcées).
 *
 * Déclaration employeur (annuelle) : annexe I alimentée par les bulletins validés, autres annexes
 * par les retenues à la source des DM (lignes des comptes de retenue, par bénéficiaire), lignes
 * manuelles en plus ; récapitulatif par code et contrôle avec les DM clôturées.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lignes_liasse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('formulaire', 10);          // actif | passif | resultat | flux | fiscal
            $table->unsignedSmallInteger('ordre');
            $table->string('code', 12);
            $table->string('libelle', 300);
            $table->string('type', 20);                // RUBRIQUE | COMPTE | SAISIE_MANUELLE | COMPTE_SAISIE | FORMULE | FORMULE_SAISIE
            $table->unsignedTinyInteger('niveau')->default(0);
            $table->string('parent_code', 12)->nullable();
            $table->string('calcul', 20);              // solde | mouvement | variation | total | total_positif | total_negatif | tresorerie_debut | tresorerie_fin | saisie
            $table->string('sens', 6)->default('debit');
            $table->string('plages')->nullable();
            $table->string('formule', 500)->nullable();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('liasses_fiscales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->cascadeOnDelete();
            $table->string('statut', 10)->default('brouillon');   // brouillon | validee
            $table->timestamp('validee_le')->nullable();
            $table->timestamps();
            $table->unique(['entreprise_id', 'exercice_id']);
        });

        Schema::create('saisies_liasse', function (Blueprint $table) {
            $table->id();
            $table->foreignId('liasse_fiscale_id')->constrained('liasses_fiscales')->cascadeOnDelete();
            $table->string('code', 12);
            $table->decimal('valeur', 15, 3);
            $table->unique(['liasse_fiscale_id', 'code']);
        });

        Schema::table('rubriques_dm', function (Blueprint $table) {
            $table->string('code_de', 10)->nullable()->after('par_defaut');   // code de nature de la déclaration employeur (A121, A214-1…)
        });
        foreach (RubriquesDmParDefaut::CODES_DE as $code => $codeDe) {
            DB::table('rubriques_dm')->where('code', $code)->update(['code_de' => $codeDe]);
        }

        Schema::create('declarations_employeur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->string('statut', 10)->default('brouillon');   // brouillon | cloturee
            $table->timestamp('cloturee_le')->nullable();
            $table->date('deposee_le')->nullable();
            $table->string('reference_depot', 50)->nullable();
            $table->timestamps();
            $table->unique(['entreprise_id', 'annee']);
        });

        Schema::create('lignes_declaration_employeur', function (Blueprint $table) {
            $table->id();
            $table->foreignId('declaration_id')->constrained('declarations_employeur')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->unsignedTinyInteger('annexe');
            $table->string('code', 10);                    // code de nature (A121, A214-1…)
            $table->foreignId('salarie_id')->nullable()->constrained('salaries')->nullOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->nullOnDelete();
            $table->string('nature_personne', 20)->default('personne_morale'); // personne_physique | salarie | personne_morale
            $table->string('type_identifiant', 20)->nullable();  // matricule_fiscal | cin | carte_sejour | non_resident
            $table->string('identifiant', 30)->nullable();
            $table->string('beneficiaire');                       // nom et prénom, ou raison sociale
            $table->string('situation_familiale', 20)->nullable();
            $table->unsignedTinyInteger('enfants')->nullable();
            $table->string('emploi')->nullable();
            $table->string('adresse')->nullable();
            $table->decimal('taux', 7, 4)->nullable();
            $table->decimal('assiette', 15, 3)->default(0);       // brut / montant soumis
            $table->decimal('retenue', 15, 3)->default(0);
            $table->decimal('css', 15, 3)->default(0);            // annexe I : contribution sociale de solidarité
            $table->decimal('net_servi', 15, 3)->default(0);
            $table->boolean('manuelle')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_declaration_employeur');
        Schema::dropIfExists('declarations_employeur');
        Schema::table('rubriques_dm', fn (Blueprint $table) => $table->dropColumn('code_de'));
        Schema::dropIfExists('saisies_liasse');
        Schema::dropIfExists('liasses_fiscales');
        Schema::dropIfExists('lignes_liasse');
    }
};
