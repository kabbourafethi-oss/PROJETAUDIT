<?php

use App\Domains\Integration\Actions\InitialiserTypesModeles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11b — Génération d'écritures à partir d'une source externe (modèle Kompta / Novia).
 *
 *  - types_modeles_integration (cabinet) : Achat marchandises, Achat honoraires, Vente marchandises,
 *    Encaissement banque, RS sur achat… ;
 *  - modeles_integration (dossier) : journal, libellé et lignes « type de montant → compte, sens » ;
 *  - tiers_externes : tiers de la source externe et leur tiers comptable ;
 *  - pieces_externes : factures et paiements reçus (fichier ou API), à vérifier puis intégrer ;
 *  - cles_integration : jetons d'accès de l'API d'intégration, par dossier.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('types_modeles_integration', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('libelle', 100);
            $table->string('famille', 10);              // ACHAT | VENTE | AUTRES | RS_ACHAT | RS_VENTE
            $table->string('nature', 15);               // achat | avoir_achat | vente | avoir_vente | encaissement | decaissement | rs_achat | rs_vente
            $table->string('compte_defaut', 10)->nullable();   // compte de charge / produit / trésorerie proposé
            $table->string('journal_defaut', 10)->nullable();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('modeles_integration', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('type_modele_id')->constrained('types_modeles_integration')->restrictOnDelete();
            $table->string('code', 40);
            $table->string('libelle', 100);
            $table->string('libelle_ecriture', 150);      // variables : {numero} {tiers} {date}
            $table->foreignId('journal_id')->constrained('journaux')->restrictOnDelete();
            $table->boolean('par_defaut')->default(false); // modèle retenu pour les pièces de cette nature
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::create('lignes_modele_integration', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modele_integration_id')->constrained('modeles_integration')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('type_montant', 25);
            $table->foreignId('compte_id')->nullable()->constrained('plan_comptable')->restrictOnDelete(); // vide = compte du tiers
            $table->foreignId('operation_tresorerie_id')->nullable()->constrained('operations_tresorerie')->nullOnDelete();
            $table->string('sens', 15);                   // debit | credit | debit_credit
        });

        Schema::create('tiers_externes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('identifiant', 50);            // identifiant dans la source externe
            $table->string('type', 12);                   // client | fournisseur
            $table->string('raison_sociale')->nullable();
            $table->string('nom')->nullable();
            $table->string('prenom')->nullable();
            $table->string('matricule_fiscal', 30)->nullable();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['entreprise_id', 'type', 'identifiant']);
        });

        Schema::create('pieces_externes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('source', 10);                 // fichier | api
            $table->string('categorie', 25);              // facture_client | facture_fournisseur | paiement_client | paiement_fournisseur
            $table->string('type_modele_code', 40)->nullable();
            $table->string('numero', 50);
            $table->date('date');
            $table->foreignId('tiers_externe_id')->nullable()->constrained('tiers_externes')->nullOnDelete();
            $table->string('devise', 3)->default('TND');
            $table->json('montants');                     // type de montant → montant
            $table->decimal('total_ttc', 15, 3);
            $table->decimal('total_paiement', 15, 3)->default(0);
            $table->string('statut', 12)->default('a_integrer'); // a_integrer | integree | erreur | ignoree
            $table->string('message')->nullable();
            $table->string('detection')->nullable();      // anomalie détectée (doublon probable…)
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->string('empreinte', 64);
            $table->timestamps();
            $table->unique(['entreprise_id', 'empreinte']);
            $table->index(['entreprise_id', 'categorie', 'statut']);
        });

        Schema::create('cles_integration', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('nom', 100);
            $table->string('prefixe', 12);                // affiché pour reconnaître la clé
            $table->string('empreinte', 64)->unique();    // SHA-256 du jeton (jamais stocké en clair)
            $table->timestamp('derniere_utilisation_le')->nullable();
            $table->timestamp('revoquee_le')->nullable();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (DB::table('cabinets')->pluck('id') as $cabinetId) {
            InitialiserTypesModeles::pourCabinet((int) $cabinetId);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cles_integration');
        Schema::dropIfExists('pieces_externes');
        Schema::dropIfExists('tiers_externes');
        Schema::dropIfExists('lignes_modele_integration');
        Schema::dropIfExists('modeles_integration');
        Schema::dropIfExists('types_modeles_integration');
    }
};
