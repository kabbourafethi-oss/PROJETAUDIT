<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 12a — tâches du cabinet (« Mes tâches » / tickets de Kompta) et leurs commentaires.
 *
 * Une tâche porte éventuellement sur un dossier, est assignée à un utilisateur du cabinet, a une
 * échéance, une priorité et un statut. Les tâches automatiques (alertes du contrôle général) ont une
 * clé d'origine qui évite de les créer deux fois tant qu'elles sont ouvertes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->nullable()->constrained('entreprises')->cascadeOnDelete();
            $table->string('titre');
            $table->text('description')->nullable();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->date('echeance')->nullable();
            $table->string('priorite', 10)->default('normale');   // basse | normale | haute | urgente
            $table->string('statut', 10)->default('ouverte');      // ouverte | en_cours | terminee | annulee
            $table->string('origine', 12)->default('manuelle');    // manuelle | controle
            $table->string('cle_origine', 100)->nullable();        // ex. controle:12:caisse_creditrice
            $table->string('lien')->nullable();                    // écran de traitement
            $table->timestamp('terminee_le')->nullable();
            $table->timestamp('rappel_le')->nullable();            // dernier rappel d'échéance envoyé
            $table->timestamps();
            $table->index(['cabinet_id', 'statut', 'echeance']);
            $table->index(['assignee_id', 'statut']);
        });

        Schema::create('commentaires_taches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tache_id')->constrained('taches')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('texte');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commentaires_taches');
        Schema::dropIfExists('taches');
    }
};
