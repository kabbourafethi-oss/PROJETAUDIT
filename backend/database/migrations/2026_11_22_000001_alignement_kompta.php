<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 bis — alignement sur Kompta :
 *  - opérations de trésorerie du dossier, affectées ligne par ligne (état des flux, méthode directe) ;
 *  - options des journaux : contrôle des n° de document en double, numérotation annuelle ou
 *    mensuelle, journal provisoire (non validable), journal intégré (alimenté par intégration) ;
 *  - mois de numérotation des pièces (0 = numérotation annuelle) ;
 *  - coefficient des lignes de modèle (modèles enregistrés depuis une pièce).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_tresorerie', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->string('rubrique', 10)->nullable();   // rubrique du modèle de flux (méthode directe), ex. « G1 »
            $table->boolean('visible')->default(true);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();
            $table->unique(['entreprise_id', 'code']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->foreignId('operation_tresorerie_id')->nullable()->after('taux_taxe_id')
                ->constrained('operations_tresorerie')->restrictOnDelete();
        });

        Schema::table('journaux', function (Blueprint $table) {
            $table->boolean('controle_doublon')->default(false)->after('contrepartie_id');
            $table->string('numerotation', 10)->default('annuelle')->after('controle_doublon');
            $table->boolean('provisoire')->default(false)->after('numerotation');
            $table->boolean('integre')->default(false)->after('provisoire');
        });

        Schema::table('ecritures', function (Blueprint $table) {
            $table->unsignedTinyInteger('mois_numerotation')->default(0)->after('numero_piece');
        });
        Schema::table('ecritures', function (Blueprint $table) {
            $table->dropUnique(['journal_id', 'exercice_id', 'numero_piece']);
            $table->unique(['journal_id', 'exercice_id', 'mois_numerotation', 'numero_piece'], 'ecritures_numerotation_unique');
        });

        Schema::table('lignes_modele_ecriture', function (Blueprint $table) {
            $table->decimal('coefficient', 12, 8)->nullable()->after('formule');
        });
    }

    public function down(): void
    {
        Schema::table('lignes_modele_ecriture', fn (Blueprint $table) => $table->dropColumn('coefficient'));
        Schema::table('ecritures', function (Blueprint $table) {
            $table->dropUnique('ecritures_numerotation_unique');
            $table->unique(['journal_id', 'exercice_id', 'numero_piece']);
        });
        Schema::table('ecritures', fn (Blueprint $table) => $table->dropColumn('mois_numerotation'));
        Schema::table('journaux', fn (Blueprint $table) => $table->dropColumn(['controle_doublon', 'numerotation', 'provisoire', 'integre']));
        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->dropConstrainedForeignId('operation_tresorerie_id');
        });
        Schema::dropIfExists('operations_tresorerie');
    }
};
