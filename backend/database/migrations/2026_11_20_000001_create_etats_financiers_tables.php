<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modèles d'états financiers du cabinet (bilan, état de résultat, flux de trésorerie) :
 * des rubriques décrites par des plages de comptes ou des formules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modeles_etats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('libelle');
            $table->string('type', 20);                          // bilan_actif, bilan_passif, resultat, flux
            $table->string('comptes_tresorerie')->nullable();    // flux : définition de la trésorerie (ex. « 53, 54, 58 »)
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('rubriques_etats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modele_etat_id')->constrained('modeles_etats')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('code', 20);
            $table->string('libelle');
            $table->unsignedTinyInteger('niveau')->default(1);  // 0 = titre de section, 1, 2 = détail
            // titre | solde | mouvement | variation | tresorerie | tresorerie_debut | tresorerie_fin | total
            $table->string('type', 20);
            $table->string('sens', 6)->default('debit');          // debit : D − C ; credit : C − D
            $table->string('plages')->nullable();                  // ex. « 22:23, -282, 41(D) »
            $table->string('formule')->nullable();                 // ex. « AC1+AC2-AC3 »
            $table->string('note', 10)->nullable();               // renvoi aux notes aux états financiers
            $table->boolean('gras')->default(false);
            $table->unique(['modele_etat_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rubriques_etats');
        Schema::dropIfExists('modeles_etats');
    }
};
