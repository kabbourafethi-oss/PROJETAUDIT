<?php

use App\Domains\Assets\Http\Controllers\FamilleImmobilisationController;
use App\Domains\Assets\Http\Controllers\ImmobilisationController;
use App\Domains\Assets\Http\Controllers\ModeleFamilleImmobilisationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('modeles/familles-immobilisation', ModeleFamilleImmobilisationController::class)
        ->parameters(['familles-immobilisation' => 'id'])->names('modeles.familles-immobilisation');

    Route::middleware('contexte:entreprise')->group(function () {
        Route::apiResource('familles-immobilisation', FamilleImmobilisationController::class)->parameters(['familles-immobilisation' => 'id']);
        Route::apiResource('immobilisations', ImmobilisationController::class)->parameters(['immobilisations' => 'id']);
        Route::post('immobilisations/{id}/ceder', [ImmobilisationController::class, 'ceder'])->name('immobilisations.ceder');
        Route::delete('immobilisations/{id}/cession', [ImmobilisationController::class, 'annulerCession'])->name('immobilisations.annuler-cession');
    });

    // Dotations et tableau : rattachés à l'exercice en cours
    Route::middleware('contexte:requis')->group(function () {
        Route::get('dotations/apercu', [ImmobilisationController::class, 'apercuDotations'])->name('dotations.apercu');
        Route::post('dotations', [ImmobilisationController::class, 'comptabiliserDotations'])->name('dotations.comptabiliser');
        Route::get('immobilisations-tableau', [ImmobilisationController::class, 'tableau'])->name('immobilisations.tableau');
    });
});
