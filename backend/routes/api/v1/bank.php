<?php

use App\Domains\Bank\Http\Controllers\CompteBancaireController;
use App\Domains\Bank\Http\Controllers\FormatReleveController;
use App\Domains\Bank\Http\Controllers\RapprochementController;
use App\Domains\Bank\Http\Controllers\RegleAffectationController;
use App\Domains\Bank\Http\Controllers\ReleveController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Formats de relevés : paramétrage du cabinet
    Route::apiResource('formats-releves', FormatReleveController::class)->parameters(['formats-releves' => 'id']);

    Route::middleware('contexte:entreprise')->group(function () {
        Route::apiResource('comptes-bancaires', CompteBancaireController::class)->parameters(['comptes-bancaires' => 'id']);
        Route::apiResource('regles-affectation', RegleAffectationController::class)->parameters(['regles-affectation' => 'id']);

        Route::get('releves', [ReleveController::class, 'index'])->name('releves.index');
        Route::post('releves', [ReleveController::class, 'store'])->name('releves.store');
        Route::delete('releves/{id}', [ReleveController::class, 'destroy'])->name('releves.destroy');
        Route::get('releves-lignes', [ReleveController::class, 'lignes'])->name('releves.lignes');
        Route::patch('releves-lignes/{id}', [ReleveController::class, 'majLigne'])->name('releves.lignes.maj');
        Route::post('releves/appliquer-regles', [ReleveController::class, 'appliquerRegles'])->name('releves.regles');
        Route::post('releves/generer-ecritures', [ReleveController::class, 'genererEcritures'])->name('releves.generer');

        Route::get('rapprochement', [RapprochementController::class, 'candidats'])->name('rapprochement.candidats');
        Route::post('rapprochement', [RapprochementController::class, 'rapprocher'])->name('rapprochement.rapprocher');
        Route::post('rapprochement/delier', [RapprochementController::class, 'delier'])->name('rapprochement.delier');
        Route::post('rapprochement/auto', [RapprochementController::class, 'automatique'])->name('rapprochement.auto');
    });

    // L'état de rapprochement s'appuie sur le solde comptable de l'exercice
    Route::get('rapprochement/etat', [RapprochementController::class, 'etat'])->middleware('contexte:requis')->name('rapprochement.etat');
});
