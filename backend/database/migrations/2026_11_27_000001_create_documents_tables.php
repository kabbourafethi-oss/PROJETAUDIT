<?php

use App\Domains\Documents\Actions\InitialiserClasseur;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10a — documents comptables (modèle Kompta).
 *
 *  - classeur du cabinet : familles de documents (Achat, Vente, Banque…) et types (Facture achat…) ;
 *  - documents d'un dossier : fichier déposé (envoi simple ou multiple, par mois et par type),
 *    statut du document, statut OCR, données lues (texte et champs), lien vers les écritures
 *    qu'il justifie (ecritures.document_id, colonne prévue depuis la phase 3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('familles_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle', 100);
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->string('journal_code', 10)->nullable();   // journal proposé au traitement
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('types_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('famille_document_id')->nullable()->constrained('familles_documents')->nullOnDelete();
            $table->string('code', 30);
            $table->string('libelle', 100);
            $table->string('nature', 15)->nullable();          // achat | avoir_achat | vente | avoir_vente : proposition d'écriture
            $table->string('journal_code', 10)->nullable();    // remplace le journal de la famille
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->unique(['cabinet_id', 'code']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cabinet_id')->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('entreprise_id')->constrained('entreprises')->cascadeOnDelete();
            $table->foreignId('type_document_id')->nullable()->constrained('types_documents')->nullOnDelete();
            $table->string('numero', 20);                       // n° de pièce comptable : AAAA-MM-0001
            $table->unsignedSmallInteger('annee');
            $table->unsignedTinyInteger('mois');
            $table->string('nom_fichier');
            $table->string('chemin');
            $table->string('mime', 100);
            $table->unsignedBigInteger('taille');
            $table->string('empreinte', 64);                    // SHA-256 : détection des doublons
            $table->date('date_piece')->nullable();
            $table->string('description')->nullable();
            $table->string('statut', 25)->default('envoye');
            $table->string('motif_rejet')->nullable();
            $table->string('statut_ocr', 15)->default('non_analyse'); // non_analyse | en_cours | termine | echec
            $table->string('moteur_ocr', 30)->nullable();
            $table->longText('texte_ocr')->nullable();
            $table->json('donnees_ocr')->nullable();             // champs lus : date, numéro, matricule fiscal, HT, TVA, TTC…
            $table->string('message_ocr')->nullable();
            $table->foreignId('envoye_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('envoye_le')->nullable();
            $table->timestamps();
            $table->unique(['entreprise_id', 'numero']);
            $table->index(['entreprise_id', 'annee', 'mois']);
            $table->index(['entreprise_id', 'statut']);
            $table->index(['entreprise_id', 'empreinte']);
        });

        Schema::table('ecritures', function (Blueprint $table) {
            $table->index('document_id');
        });

        // Classeur par défaut des cabinets existants
        foreach (DB::table('cabinets')->pluck('id') as $cabinetId) {
            InitialiserClasseur::pourCabinet((int) $cabinetId);
        }
    }

    public function down(): void
    {
        Schema::table('ecritures', fn (Blueprint $table) => $table->dropIndex(['document_id']));
        Schema::dropIfExists('documents');
        Schema::dropIfExists('types_documents');
        Schema::dropIfExists('familles_documents');
    }
};
