<?php

use App\Domains\Core\Http\Controllers\AuthController;
use App\Domains\Core\Http\Controllers\ContexteController;
use App\Domains\Core\Http\Controllers\EntrepriseController;
use App\Domains\Core\Http\Controllers\ExerciceController;
use App\Domains\Core\Http\Controllers\NotificationController;
use App\Domains\Core\Http\Controllers\PreferencesNotificationsController;
use App\Domains\Core\Http\Controllers\Referentiels\ActiviteController;
use App\Domains\Core\Http\Controllers\Referentiels\DeviseController;
use App\Domains\Core\Http\Controllers\Referentiels\FormeJuridiqueController;
use App\Domains\Core\Http\Controllers\UtilisateurController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');

    // Dossiers et exercices
    Route::apiResource('entreprises', EntrepriseController::class);
    Route::get('/entreprises/{entreprise}/exercices', [EntrepriseController::class, 'exercices'])->name('entreprises.exercices');
    Route::post('/entreprises/{entreprise}/exercices', [ExerciceController::class, 'store'])->name('exercices.store');
    Route::post('/entreprises/{entreprise}/appliquer-modeles', [EntrepriseController::class, 'appliquerModeles'])->name('entreprises.appliquer-modeles');
    Route::get('/exercices/{exercice}/periodes', [ExerciceController::class, 'periodes'])->name('exercices.periodes');
    Route::delete('/exercices/{exercice}', [ExerciceController::class, 'destroy'])->name('exercices.destroy');

    // Profile → Gestion profile (utilisateurs du cabinet)
    Route::apiResource('utilisateurs', UtilisateurController::class)->except('show')->parameters(['utilisateurs' => 'id']);

    // Référentiels du cabinet
    Route::apiResource('formes-juridiques', FormeJuridiqueController::class)->parameters(['formes-juridiques' => 'id']);
    Route::apiResource('activites', ActiviteController::class)->parameters(['activites' => 'id']);
    Route::apiResource('devises', DeviseController::class)->parameters(['devises' => 'id']);

    // Notifications de l'utilisateur connecté (cabinet et clients)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/tout-lire', [NotificationController::class, 'toutLire'])->name('notifications.tout-lire');
    Route::get('/notifications/preferences', [PreferencesNotificationsController::class, 'show'])->name('notifications.preferences');
    Route::put('/notifications/preferences', [PreferencesNotificationsController::class, 'update'])->name('notifications.preferences.maj');
    Route::post('/notifications/{id}/lire', [NotificationController::class, 'lire'])->name('notifications.lire');

    Route::get('/contexte', [ContexteController::class, 'show'])
        ->middleware('contexte:requis')
        ->name('contexte.show');
});
