<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8a — Paie : paramétrage, moteur de calcul (opérandes + rubriques), salariés, bulletins.
 *
 * Modèle repris de Kompta :
 *  - une RUBRIQUE est une ligne du bulletin : montant = formule (Nombre / Base / Taux) dont chaque
 *    terme est un OPÉRANDE (ou une constante), avec un sens (gain, retenue, patronal, info) et sa
 *    contribution (+1 / −1 / 0) à chacun des cinq cumuls : brut, cotisations salariales,
 *    cotisations patronales, net imposable, net à payer ;
 *  - un OPÉRANDE est une valeur nommée : constante, donnée du salarié, élément saisi du mois,
 *    paramètre, taux social, cumul, calcul, test ou barème à tranches. Il est versionné par date
 *    d'effet : un nouveau barème est une nouvelle version, l'ancienne reste pour les mois passés.
 * Aucun taux ni barème n'est écrit dans le code. Montants en DECIMAL(15,3).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Taux sociaux du cabinet (CNSS par régime, FOPROLOS…), datés.
        Schema::create('taux_sociaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->decimal('taux_salarial', 7, 4)->default(0);   // en %
            $table->decimal('taux_patronal', 7, 4)->default(0);   // en %
            $table->date('effet_debut');
            $table->date('effet_fin')->nullable();
            $table->timestamps();
            $table->index(['cabinet_id', 'code']);
        });

        // Paramètres de paie du dossier (une ligne par entreprise).
        Schema::create('parametres_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->unique()->constrained('entreprises')->cascadeOnDelete();
            $table->string('mode_irpp', 10)->default('mensuel');         // mensuel | ajuste
            $table->unsignedTinyInteger('mois_reference')->default(12);
            $table->decimal('taux_accident_travail', 7, 4)->default(0.4); // en %
            $table->decimal('taux_tfp', 7, 4)->default(1);                // en %
            $table->string('regime_defaut', 20)->default('CNSS_RG');
            $table->decimal('heures_mensuelles', 7, 2)->default(173.33);
            $table->timestamps();
        });

        // Listes de paramétrage (qualifications, fonctions, départements, types de contrat…).
        Schema::create('listes_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['entreprise_id', 'type', 'libelle']);
        });

        Schema::create('memos_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('operandes_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('libelle');
            $table->string('type', 20);        // constante, salarie, saisie, parametre, taux_social, cumul, calcul, test, tranche
            $table->string('memo', 20)->nullable();
            $table->json('definition');
            $table->date('effet_debut')->nullable();
            $table->date('effet_fin')->nullable();
            $table->timestamps();
            $table->index(['entreprise_id', 'code']);
        });

        Schema::create('rubriques_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->unsignedSmallInteger('ordre')->default(100);
            $table->string('type', 20);        // brut, non_soumis, cotisation, impot, sous_total
            $table->string('memo', 20)->nullable();
            $table->string('sens', 10);        // gain, retenue, patronal, info
            $table->string('formule', 10);
            $table->string('nombre', 40)->nullable();   // code d'opérande ou constante
            $table->string('base', 40)->nullable();
            $table->string('taux', 40)->nullable();
            $table->tinyInteger('c_brut')->default(0);
            $table->tinyInteger('c_cot_sal')->default(0);
            $table->tinyInteger('c_cot_pat')->default(0);
            $table->tinyInteger('c_imposable')->default(0);
            $table->tinyInteger('c_net')->default(0);
            $table->boolean('imprimable')->default(true);
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('modeles_bulletin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('modele_bulletin_rubrique', function (Blueprint $table) {
            $table->foreignId('modele_bulletin_id')->constrained('modeles_bulletin')->cascadeOnDelete();
            $table->foreignId('rubrique_paie_id')->constrained('rubriques_paie')->cascadeOnDelete();
            $table->primary(['modele_bulletin_id', 'rubrique_paie_id']);
        });

        Schema::create('salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('matricule', 20);
            $table->string('nom');
            $table->string('prenom');
            $table->string('cin', 12)->nullable();
            $table->date('date_naissance')->nullable();
            $table->string('matricule_cnss', 20)->nullable();
            $table->date('date_embauche');
            $table->date('date_sortie')->nullable();
            $table->string('qualification')->nullable();
            $table->string('fonction')->nullable();
            $table->string('departement')->nullable();
            $table->string('type_contrat', 30)->nullable();
            $table->string('regime', 20)->default('CNSS_RG');        // code de taux social
            $table->string('type_paie', 10)->default('mensuelle');  // mensuelle | horaire
            $table->decimal('salaire_base', 15, 3)->default(0);
            $table->decimal('taux_horaire', 15, 3)->default(0);
            $table->decimal('heures_mensuelles', 7, 2)->nullable();
            $table->boolean('chef_famille')->default(false);
            $table->unsignedTinyInteger('enfants_charge')->default(0);
            $table->unsignedTinyInteger('enfants_etudiants')->default(0);
            $table->unsignedTinyInteger('enfants_handicapes')->default(0);
            $table->foreignId('modele_bulletin_id')->nullable()->constrained('modeles_bulletin')->nullOnDelete();
            $table->string('rib', 20)->nullable();
            $table->string('banque')->nullable();
            $table->string('mode_paiement', 10)->default('virement');
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'matricule']);
        });

        Schema::create('bulletins_paie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('salarie_id')->constrained('salaries')->restrictOnDelete();
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->string('statut', 12)->default('brouillard');   // brouillard | valide
            $table->json('elements')->nullable();                   // éléments variables saisis (code → valeur)
            $table->decimal('brut', 15, 3)->default(0);
            $table->decimal('cot_sal', 15, 3)->default(0);
            $table->decimal('cot_pat', 15, 3)->default(0);
            $table->decimal('imposable', 15, 3)->default(0);
            $table->decimal('net', 15, 3)->default(0);
            $table->json('montants')->nullable();                   // montant par code de rubrique (cumuls annuels)
            $table->json('trace')->nullable();                      // valeurs des opérandes utilisées (contrôle)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('valide_le')->nullable();
            $table->timestamps();
            $table->unique(['salarie_id', 'annee', 'mois']);
            $table->index(['entreprise_id', 'annee', 'mois']);
        });

        Schema::create('lignes_bulletin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bulletin_paie_id')->constrained('bulletins_paie')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('sens', 10);
            $table->decimal('nombre', 15, 4)->nullable();
            $table->decimal('base', 15, 3)->nullable();
            $table->decimal('taux', 9, 4)->nullable();
            $table->decimal('montant', 15, 3);
            $table->boolean('imprimable')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_bulletin');
        Schema::dropIfExists('bulletins_paie');
        Schema::dropIfExists('salaries');
        Schema::dropIfExists('modele_bulletin_rubrique');
        Schema::dropIfExists('modeles_bulletin');
        Schema::dropIfExists('rubriques_paie');
        Schema::dropIfExists('operandes_paie');
        Schema::dropIfExists('memos_paie');
        Schema::dropIfExists('listes_paie');
        Schema::dropIfExists('parametres_paie');
        Schema::dropIfExists('taux_sociaux');
    }
};
