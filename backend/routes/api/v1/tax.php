<?php

use App\Domains\Tax\Http\Controllers\DeclarationEmployeurController;
use App\Domains\Tax\Http\Controllers\DeclarationMensuelleController;
use App\Domains\Tax\Http\Controllers\LiasseFiscaleController;
use App\Domains\Tax\Http\Controllers\RubriqueDmController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'contexte:entreprise'])->prefix('dm')->name('dm.')->group(function () {
    Route::apiResource('rubriques', RubriqueDmController::class)->parameters(['rubriques' => 'id']);
    Route::get('parametres', [DeclarationMensuelleController::class, 'parametres'])->name('parametres');
    Route::put('parametres', [DeclarationMensuelleController::class, 'majParametres'])->name('parametres.maj');

    Route::get('declarations', [DeclarationMensuelleController::class, 'annee'])->name('annee');
    Route::post('declarations/calculer', [DeclarationMensuelleController::class, 'calculer'])->name('calculer');
    Route::post('declarations/ignorer', [DeclarationMensuelleController::class, 'ignorer'])->name('ignorer');
    Route::get('declarations/{id}', [DeclarationMensuelleController::class, 'show'])->name('show');
    Route::get('declarations/{id}/pdf', [DeclarationMensuelleController::class, 'pdf'])->name('pdf');
    Route::put('declarations/{id}/lignes/{ligne}', [DeclarationMensuelleController::class, 'saisir'])->name('saisir');
    Route::post('declarations/{id}/deposer', [DeclarationMensuelleController::class, 'deposer'])->name('deposer');
    Route::post('declarations/{id}/integrer', [DeclarationMensuelleController::class, 'integrer'])->name('integrer');
    Route::post('declarations/{id}/{action}', [DeclarationMensuelleController::class, 'action'])->whereIn('action', ['recalculer', 'cloturer', 'rouvrir', 'rectifier'])->name('action');

    Route::get('suivi', [DeclarationMensuelleController::class, 'suivi'])->name('suivi');
    Route::post('suivi/affecter', [DeclarationMensuelleController::class, 'affecter'])->name('affecter');
    Route::get('recapitulatif', [DeclarationMensuelleController::class, 'recapitulatif'])->name('recapitulatif');
});

// Déclaration employeur (phase 9b)
Route::middleware(['auth:sanctum', 'contexte:entreprise'])->prefix('de')->name('de.')->group(function () {
    Route::get('declaration', [DeclarationEmployeurController::class, 'show'])->name('show');
    Route::post('declaration/generer', [DeclarationEmployeurController::class, 'generer'])->name('generer');
    Route::get('declaration/{id}/export', [DeclarationEmployeurController::class, 'export'])->name('export');
    Route::post('declaration/{id}/deposer', [DeclarationEmployeurController::class, 'deposer'])->name('deposer');
    Route::post('declaration/{id}/lignes', [DeclarationEmployeurController::class, 'enregistrerLigne'])->name('lignes.store');
    Route::put('declaration/{id}/lignes/{ligne}', [DeclarationEmployeurController::class, 'enregistrerLigne'])->name('lignes.update');
    Route::delete('declaration/{id}/lignes/{ligne}', [DeclarationEmployeurController::class, 'supprimerLigne'])->name('lignes.destroy');
    Route::post('declaration/{id}/{action}', [DeclarationEmployeurController::class, 'action'])->whereIn('action', ['cloturer', 'rouvrir'])->name('action');
});

// Liasse fiscale de l'exercice du contexte (phase 9b)
Route::middleware(['auth:sanctum', 'contexte:entreprise', 'contexte:requis'])->prefix('liasse')->name('liasse.')->group(function () {
    Route::get('/', [LiasseFiscaleController::class, 'show'])->name('show');
    Route::get('controle', [LiasseFiscaleController::class, 'controle'])->name('controle');
    Route::get('export', [LiasseFiscaleController::class, 'export'])->name('export');
    Route::put('saisies/{code}', [LiasseFiscaleController::class, 'saisir'])->name('saisir');
    Route::put('lignes/{id}', [LiasseFiscaleController::class, 'majLigne'])->name('lignes.maj');
    Route::post('{action}', [LiasseFiscaleController::class, 'action'])->whereIn('action', ['valider', 'rouvrir', 'effacer-saisies'])->name('action');
});
