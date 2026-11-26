<?php

use App\Domains\Accounting\Http\Controllers\ClotureController;
use App\Domains\Accounting\Http\Controllers\CompteController;
use App\Domains\Accounting\Http\Controllers\EcritureController;
use App\Domains\Accounting\Http\Controllers\EtatController;
use App\Domains\Accounting\Http\Controllers\EtatFinancierController;
use App\Domains\Accounting\Http\Controllers\FamilleJournalController;
use App\Domains\Accounting\Http\Controllers\ImportController;
use App\Domains\Accounting\Http\Controllers\JournalController;
use App\Domains\Accounting\Http\Controllers\LettrageController;
use App\Domains\Accounting\Http\Controllers\ModeleCompteController;
use App\Domains\Accounting\Http\Controllers\ModeleEcritureController;
use App\Domains\Accounting\Http\Controllers\ModeleEtatController;
use App\Domains\Accounting\Http\Controllers\ModeleFamilleJournalController;
use App\Domains\Accounting\Http\Controllers\ModeleJournalController;
use App\Domains\Accounting\Http\Controllers\OperationTresorerieController;
use App\Domains\Accounting\Http\Controllers\RechercheEcritureController;
use App\Domains\Accounting\Http\Controllers\RemplacementCompteController;
use App\Domains\Accounting\Http\Controllers\TauxTaxeController;
use App\Domains\Accounting\Http\Controllers\TiersController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Modèles de configuration du cabinet
    Route::prefix('modeles')->name('modeles.')->group(function () {
        Route::apiResource('comptes', ModeleCompteController::class)->parameters(['comptes' => 'id']);
        Route::apiResource('familles-journaux', ModeleFamilleJournalController::class)->parameters(['familles-journaux' => 'id']);
        Route::apiResource('journaux', ModeleJournalController::class)->parameters(['journaux' => 'id']);
    });

    Route::apiResource('taux-taxes', TauxTaxeController::class)->parameters(['taux-taxes' => 'id']);

    // Modèles d'états financiers (cabinet)
    Route::get('modeles-etats', [ModeleEtatController::class, 'index'])->name('modeles-etats.index');
    Route::put('modeles-etats/{id}', [ModeleEtatController::class, 'update'])->name('modeles-etats.update');
    Route::post('modeles-etats/{id}/reinitialiser', [ModeleEtatController::class, 'reinitialiser'])->name('modeles-etats.reinitialiser');

    // Référentiels du dossier en cours (en-tête X-Entreprise-Id obligatoire)
    Route::middleware('contexte:entreprise')->group(function () {
        Route::apiResource('comptes', CompteController::class)->parameters(['comptes' => 'id']);
        Route::apiResource('familles-journaux', FamilleJournalController::class)->parameters(['familles-journaux' => 'id']);
        Route::apiResource('journaux', JournalController::class)->parameters(['journaux' => 'id']);
        Route::apiResource('tiers', TiersController::class)->parameters(['tiers' => 'id']);
        Route::apiResource('operations-tresorerie', OperationTresorerieController::class)->parameters(['operations-tresorerie' => 'id']);
        Route::apiResource('modeles-ecriture', ModeleEcritureController::class)->except('show')->parameters(['modeles-ecriture' => 'id']);
        Route::post('modeles-ecriture/depuis-piece', [ModeleEcritureController::class, 'depuisPiece'])->name('modeles-ecriture.depuis-piece');
        Route::post('modeles-ecriture/{id}/generer', [ModeleEcritureController::class, 'generer'])->name('modeles-ecriture.generer');

        // Lettrage (tous exercices du dossier)
        Route::get('lettrage/comptes', [LettrageController::class, 'comptes'])->name('lettrage.comptes');
        Route::get('lettrage/comptes/{id}/lignes', [LettrageController::class, 'lignes'])->name('lettrage.lignes');
        Route::post('lettrage', [LettrageController::class, 'store'])->name('lettrage.store');
        Route::post('lettrage/auto', [LettrageController::class, 'automatique'])->name('lettrage.auto');
        Route::delete('lettrage/{id}', [LettrageController::class, 'destroy'])->name('lettrage.destroy');
    });

    // Traitements et états : dossier ET exercice obligatoires
    Route::middleware('contexte:requis')->group(function () {
        Route::post('ecritures/valider', [EcritureController::class, 'valider'])->name('ecritures.valider');
        Route::get('ecritures/prochain-numero', [EcritureController::class, 'prochainNumero'])->name('ecritures.prochain-numero');
        Route::get('ecritures/recherche', RechercheEcritureController::class)->name('ecritures.recherche');
        Route::post('ecritures/{id}/contrepasser', [EcritureController::class, 'contrepasser'])->name('ecritures.contrepasser');
        Route::apiResource('ecritures', EcritureController::class)->parameters(['ecritures' => 'id']);

        Route::post('remplacement-compte/apercu', [RemplacementCompteController::class, 'apercu'])->name('remplacement.apercu');
        Route::post('remplacement-compte', [RemplacementCompteController::class, 'executer'])->name('remplacement.executer');
        Route::post('remplacement-compte/reclasser', [RemplacementCompteController::class, 'reclasser'])->name('remplacement.reclasser');

        // Solde d'un compte (pied de la saisie)
        Route::get('comptes/{id}/solde', [EtatController::class, 'soldeCompte'])->name('comptes.solde');

        Route::post('imports/ecritures', [ImportController::class, 'store'])->name('imports.store');
        Route::post('imports/{id}/analyser', [ImportController::class, 'analyser'])->name('imports.analyser');
        Route::post('imports/{id}/confirmer', [ImportController::class, 'confirmer'])->name('imports.confirmer');
        Route::get('imports/{id}', [ImportController::class, 'show'])->name('imports.show');

        // États financiers SCE
        Route::prefix('etats-financiers')->name('etats-financiers.')->group(function () {
            Route::get('bilan', [EtatFinancierController::class, 'bilan'])->name('bilan');
            Route::get('resultat', [EtatFinancierController::class, 'resultat'])->name('resultat');
            Route::get('flux', [EtatFinancierController::class, 'flux'])->name('flux');
            Route::get('liasse', [EtatFinancierController::class, 'liasse'])->name('liasse');
            Route::get('rne', [EtatFinancierController::class, 'rne'])->name('rne');
        });

        // Gestion des journaux : périodes et clôture
        Route::get('cloture', [ClotureController::class, 'etat'])->name('cloture.etat');
        Route::post('cloture', [ClotureController::class, 'cloturer'])->name('cloture.cloturer');
        Route::post('cloture/rouvrir', [ClotureController::class, 'rouvrir'])->name('cloture.rouvrir');
        Route::patch('periodes/{id}', [ClotureController::class, 'periode'])->name('periodes.maj');

        Route::prefix('etats')->name('etats.')->group(function () {
            Route::get('balance', [EtatController::class, 'balance'])->name('balance');
            Route::get('grand-livre', [EtatController::class, 'grandLivre'])->name('grand-livre');
            Route::get('journaux', [EtatController::class, 'journaux'])->name('journaux');
            Route::get('interrogation', [EtatController::class, 'interrogation'])->name('interrogation');
        });
    });
});
