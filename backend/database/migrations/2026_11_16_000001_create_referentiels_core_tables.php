<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Référentiels du cabinet (formes juridiques, activités, devises) + périodes d'exercice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formes_juridiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('devises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 3);
            $table->string('libelle');
            $table->string('symbole', 10)->nullable();
            $table->unsignedTinyInteger('decimales')->default(3);
            $table->decimal('taux', 15, 6)->nullable();   // cours en TND
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::table('entreprises', function (Blueprint $table) {
            $table->foreignId('forme_juridique_id')->nullable()->after('rne')->constrained('formes_juridiques')->nullOnDelete();
            $table->foreignId('activite_id')->nullable()->after('forme_juridique_id')->constrained('activites')->nullOnDelete();
            $table->foreignId('devise_id')->nullable()->after('activite_id')->constrained('devises')->nullOnDelete();
        });

        Schema::create('periodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained('exercices')->cascadeOnDelete();
            $table->unsignedTinyInteger('numero');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 20)->default('ouverte');
            $table->timestamps();
            $table->unique(['exercice_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periodes');
        Schema::table('entreprises', function (Blueprint $table) {
            $table->dropConstrainedForeignId('devise_id');
            $table->dropConstrainedForeignId('activite_id');
            $table->dropConstrainedForeignId('forme_juridique_id');
        });
        Schema::dropIfExists('devises');
        Schema::dropIfExists('activites');
        Schema::dropIfExists('formes_juridiques');
    }
};
