<?php

use App\Domains\Dashboard\Http\Controllers\AnnonceController;
use App\Domains\Dashboard\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'contexte'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::get('kpis', [DashboardController::class, 'kpis'])->name('kpis');
    Route::get('releves', [DashboardController::class, 'releves'])->name('releves');
    Route::get('documents-clients', [DashboardController::class, 'documentsClients'])->name('documents-clients');
    Route::get('lettrage', [DashboardController::class, 'lettrage'])->name('lettrage');
    Route::get('ca-resultat', [DashboardController::class, 'caResultat'])->name('ca-resultat');
    Route::get('echeancier', [DashboardController::class, 'echeancier'])->name('echeancier');
    Route::get('disposition', [DashboardController::class, 'disposition'])->name('disposition');
    Route::put('disposition', [DashboardController::class, 'enregistrerDisposition'])->name('disposition.maj');
    Route::get('parametres', [DashboardController::class, 'parametres'])->name('parametres');
    Route::put('parametres', [DashboardController::class, 'enregistrerParametres'])->name('parametres.maj');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('annonces/actives', [AnnonceController::class, 'actives'])->name('annonces.actives');
    Route::post('annonces/{id}/masquer', [AnnonceController::class, 'masquer'])->name('annonces.masquer');
    Route::apiResource('annonces', AnnonceController::class)->parameters(['annonces' => 'id']);
});
