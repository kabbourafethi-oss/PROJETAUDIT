<?php

use App\Domains\Control\Http\Controllers\ControleController;
use App\Domains\Control\Http\Controllers\JournalErreurController;
use Illuminate\Support\Facades\Route;

// Contrôle général de l'exercice du contexte (phase 11a)
Route::middleware(['auth:sanctum', 'contexte:entreprise', 'contexte:requis'])->prefix('controle')->name('controle.')->group(function () {
    Route::get('/', [ControleController::class, 'show'])->name('show');
    Route::post('/', [ControleController::class, 'executer'])->name('executer');
    Route::get('export', [ControleController::class, 'export'])->name('export');
});

// Suivi des erreurs des traitements automatiques (tous les dossiers accessibles)
Route::middleware('auth:sanctum')->prefix('erreurs')->name('erreurs.')->group(function () {
    Route::get('/', [JournalErreurController::class, 'index'])->name('index');
    Route::post('traiter', [JournalErreurController::class, 'traiter'])->name('traiter');
    Route::delete('/', [JournalErreurController::class, 'effacer'])->name('effacer');
});
