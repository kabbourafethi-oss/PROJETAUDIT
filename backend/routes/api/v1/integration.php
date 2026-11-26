<?php

use App\Domains\Integration\Http\Controllers\ConstitutionController;
use App\Domains\Integration\Http\Controllers\IntegrationController;
use App\Domains\Integration\Http\Middleware\AuthentifierCleIntegration;
use Illuminate\Support\Facades\Route;

// Génération écriture : intégration des pièces externes du dossier du contexte (phase 11b)
Route::middleware(['auth:sanctum', 'contexte:entreprise'])->prefix('integration')->name('integration.')->group(function () {
    Route::get('references', [IntegrationController::class, 'references'])->name('references');
    Route::get('modeles', [IntegrationController::class, 'modeles'])->name('modeles');
    Route::post('modeles', [IntegrationController::class, 'enregistrerModele'])->name('modeles.store');
    Route::put('modeles/{id}', [IntegrationController::class, 'enregistrerModele'])->whereNumber('id')->name('modeles.update');
    Route::delete('modeles/{id}', [IntegrationController::class, 'supprimerModele'])->whereNumber('id')->name('modeles.destroy');

    Route::get('pieces', [IntegrationController::class, 'pieces'])->name('pieces');
    Route::post('pieces/importer', [IntegrationController::class, 'importer'])->name('pieces.importer');
    Route::get('pieces/gabarit', [IntegrationController::class, 'gabarit'])->name('pieces.gabarit');
    Route::post('pieces/detecter', [IntegrationController::class, 'detecter'])->name('pieces.detecter');
    Route::post('pieces/generer', [IntegrationController::class, 'generer'])->name('pieces.generer');
    Route::post('pieces/ignorer', [IntegrationController::class, 'ignorer'])->name('pieces.ignorer');

    Route::get('tiers', [IntegrationController::class, 'tiers'])->name('tiers');
    Route::put('tiers/{id}', [IntegrationController::class, 'rattacherTiers'])->whereNumber('id')->name('tiers.rattacher');
    Route::post('tiers/{id}/creer', [IntegrationController::class, 'creerTiers'])->whereNumber('id')->name('tiers.creer');

    Route::get('cles', [IntegrationController::class, 'cles'])->name('cles');
    Route::post('cles', [IntegrationController::class, 'creerCle'])->name('cles.store');
    Route::delete('cles/{id}', [IntegrationController::class, 'revoquerCle'])->whereNumber('id')->name('cles.revoquer');
});

// API d'intégration pour un logiciel tiers : authentification par clé du dossier
Route::middleware([AuthentifierCleIntegration::class, 'throttle:60,1'])->prefix('integration/api')->name('integration-api.')->group(function () {
    Route::post('pieces', [IntegrationController::class, 'recevoirApi'])->name('pieces');
});

// Constitution entreprise : création d'un dossier avec son écriture de constitution
Route::middleware('auth:sanctum')->post('constitution', [ConstitutionController::class, 'store'])->name('constitution.store');
