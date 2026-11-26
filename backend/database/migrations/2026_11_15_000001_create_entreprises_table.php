<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Entreprises clientes (« dossiers ») gérées par un cabinet.
 * Les clés vers formes_juridiques / activites sont ajoutées en phase 2 (référentiels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entreprises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('raison_sociale');
            $table->string('nom_commercial')->nullable();
            $table->string('matricule_fiscal', 20)->nullable();   // format 1234567/A/M/000
            $table->string('rne', 30)->nullable();
            $table->string('regime_fiscal', 20)->default('reel');
            $table->boolean('assujetti_tva')->default(true);
            $table->string('adresse')->nullable();
            $table->string('ville', 100)->nullable();
            $table->date('date_creation')->nullable();
            $table->decimal('capital', 15, 3)->nullable();
            $table->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('statut', 20)->default('actif');
            $table->string('couleur', 7)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['cabinet_id', 'code']);
            $table->index(['cabinet_id', 'statut']);
        });

        // Affectation des collaborateurs aux dossiers
        Schema::create('entreprise_user', function (Blueprint $table) {
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['entreprise_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entreprise_user');
        Schema::dropIfExists('entreprises');
    }
};
