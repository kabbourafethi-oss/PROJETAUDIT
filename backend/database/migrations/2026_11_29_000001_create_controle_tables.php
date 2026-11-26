<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11a — Contrôle général et suivi des erreurs.
 *
 *  - controles_executions : chaque lancement du contrôle général d'un exercice (résultats par contrôle) ;
 *  - journal_erreurs : erreurs et alertes des traitements automatiques (imports, lecture OCR,
 *    intégrations…), à suivre puis marquer comme traitées (« Suivi des erreurs » de Kompta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('controles_executions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('nb_erreurs')->default(0);
            $table->unsignedSmallInteger('nb_alertes')->default(0);
            $table->json('resultats');
            $table->timestamps();
            $table->index(['entreprise_id', 'exercice_id', 'created_at']);
        });

        Schema::create('journal_erreurs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->nullable()->constrained('entreprises')->cascadeOnDelete();
            $table->string('origine', 30);                  // import_ecritures | ocr | integration | releve | …
            $table->string('type_message', 10);             // erreur | alerte | info
            $table->string('message', 500);
            $table->json('contexte')->nullable();           // références utiles (document, import, ligne…)
            $table->string('statut', 10)->default('nouveau'); // nouveau | traite
            $table->foreignId('traite_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_le')->nullable();
            $table->timestamps();
            $table->index(['cabinet_id', 'entreprise_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_erreurs');
        Schema::dropIfExists('controles_executions');
    }
};
