<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tableau de bord : préférences utilisateur (disposition des widgets) et annonces du cabinet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('preferences')->nullable()->after('statut');
        });

        Schema::create('annonces', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('titre');
            $table->text('contenu');
            $table->string('lien')->nullable();
            $table->string('libelle_lien', 60)->nullable();
            $table->string('affichage', 10)->default('banniere');   // banniere, popup
            $table->date('debut');
            $table->date('fin')->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();
        });

        // « Ne plus afficher » (definitif) ou « Plus tard » (jusqu'à une date)
        Schema::create('annonce_user', function (Blueprint $table) {
            $table->foreignId('annonce_id')->constrained('annonces')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('masquee_jusqu_au')->nullable();     // null = définitivement
            $table->timestamps();
            $table->primary(['annonce_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonce_user');
        Schema::dropIfExists('annonces');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('preferences'));
    }
};
