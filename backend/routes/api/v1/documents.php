<?php

use App\Domains\Documents\Http\Controllers\DocumentController;
use App\Domains\Documents\Http\Controllers\PortailController;
use App\Domains\Documents\Http\Controllers\TypeDocumentController;
use Illuminate\Support\Facades\Route;

// Classeur du cabinet : types de documents et familles
Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('types-documents', TypeDocumentController::class)->parameters(['types-documents' => 'id']);
    Route::get('familles-documents', [DocumentController::class, 'familles'])->name('familles-documents');
    Route::get('classeur', [DocumentController::class, 'classeur'])->name('classeur');
    Route::put('classeur', [DocumentController::class, 'enregistrerClasseur'])->name('classeur.maj');
});

// Portail client (phase 10b) : dépôt et suivi des pièces des dossiers affectés
Route::middleware('auth:sanctum')->prefix('portail')->name('portail.')->group(function () {
    Route::get('dossiers', [PortailController::class, 'dossiers'])->name('dossiers');
    Route::get('types', [PortailController::class, 'types'])->name('types');
    Route::get('documents', [PortailController::class, 'index'])->name('documents.index');
    Route::post('documents', [PortailController::class, 'store'])->name('documents.store');
    Route::get('documents/{id}/fichier', [PortailController::class, 'fichier'])->whereNumber('id')->name('documents.fichier');
    Route::delete('documents/{id}', [PortailController::class, 'destroy'])->whereNumber('id')->name('documents.destroy');
});

// Documents du dossier (phase 10a)
Route::middleware(['auth:sanctum', 'contexte:entreprise'])->prefix('documents')->name('documents.')->group(function () {
    Route::get('/', [DocumentController::class, 'index'])->name('index');
    Route::post('/', [DocumentController::class, 'store'])->name('store');
    Route::post('analyser', [DocumentController::class, 'analyserPeriode'])->name('analyser-periode');
    Route::get('archive', [DocumentController::class, 'archive'])->name('archive');
    Route::get('{id}', [DocumentController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('{id}', [DocumentController::class, 'update'])->whereNumber('id')->name('update');
    Route::delete('{id}', [DocumentController::class, 'destroy'])->whereNumber('id')->name('destroy');
    Route::get('{id}/fichier', [DocumentController::class, 'fichier'])->whereNumber('id')->name('fichier');
    Route::post('{id}/analyser', [DocumentController::class, 'analyser'])->whereNumber('id')->name('analyser');
    Route::get('{id}/proposition', [DocumentController::class, 'proposition'])->whereNumber('id')->name('proposition');
});
