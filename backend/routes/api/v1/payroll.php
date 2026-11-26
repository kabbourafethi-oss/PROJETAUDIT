<?php

use App\Domains\Payroll\Http\Controllers\BulletinController;
use App\Domains\Payroll\Http\Controllers\CongeController;
use App\Domains\Payroll\Http\Controllers\ConventionController;
use App\Domains\Payroll\Http\Controllers\EtatsPaieController;
use App\Domains\Payroll\Http\Controllers\GrilleSalaireController;
use App\Domains\Payroll\Http\Controllers\ImportSalariesController;
use App\Domains\Payroll\Http\Controllers\IntegrationPaieController;
use App\Domains\Payroll\Http\Controllers\ListePaieController;
use App\Domains\Payroll\Http\Controllers\MemoPaieController;
use App\Domains\Payroll\Http\Controllers\ModeleBulletinController;
use App\Domains\Payroll\Http\Controllers\OperandePaieController;
use App\Domains\Payroll\Http\Controllers\ParametresPaieController;
use App\Domains\Payroll\Http\Controllers\PointageController;
use App\Domains\Payroll\Http\Controllers\RubriquePaieController;
use App\Domains\Payroll\Http\Controllers\SalarieController;
use App\Domains\Payroll\Http\Controllers\TauxSocialController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    // Référentiels paie du cabinet
    Route::apiResource('taux-sociaux', TauxSocialController::class)->parameters(['taux-sociaux' => 'id']);
    Route::apiResource('conventions-collectives', ConventionController::class)->parameters(['conventions-collectives' => 'id']);
    Route::apiResource('grilles-salaires', GrilleSalaireController::class)->parameters(['grilles-salaires' => 'id']);

    // Paie du dossier en cours (en-tête X-Entreprise-Id obligatoire)
    Route::middleware('contexte:entreprise')->prefix('paie')->name('paie.')->group(function () {
        Route::get('parametres', [ParametresPaieController::class, 'show'])->name('parametres.show');
        Route::put('parametres', [ParametresPaieController::class, 'update'])->name('parametres.update');
        Route::post('initialiser', [ParametresPaieController::class, 'initialiser'])->name('initialiser');
        Route::get('references', [ParametresPaieController::class, 'references'])->name('references');

        Route::apiResource('listes', ListePaieController::class)->parameters(['listes' => 'id']);
        Route::apiResource('memos', MemoPaieController::class)->parameters(['memos' => 'id']);
        Route::apiResource('operandes', OperandePaieController::class)->parameters(['operandes' => 'id']);
        Route::apiResource('rubriques', RubriquePaieController::class)->parameters(['rubriques' => 'id']);
        Route::apiResource('modeles-bulletin', ModeleBulletinController::class)->except('show')->parameters(['modeles-bulletin' => 'id']);
        Route::post('salaries/import', [ImportSalariesController::class, 'importer'])->name('salaries.import');
        Route::apiResource('salaries', SalarieController::class)->parameters(['salaries' => 'id']);

        // Gestion de paie : congés et pointage
        Route::get('conges/soldes', [CongeController::class, 'soldes'])->name('conges.soldes');
        Route::apiResource('conges', CongeController::class)->parameters(['conges' => 'id']);
        Route::get('pointages', [PointageController::class, 'index'])->name('pointages.index');
        Route::put('pointages', [PointageController::class, 'enregistrer'])->name('pointages.enregistrer');

        // Intégration comptable
        Route::get('integration/apercu', [IntegrationPaieController::class, 'apercu'])->name('integration.apercu');
        Route::post('integration/integrer', [IntegrationPaieController::class, 'integrer'])->name('integration.integrer');
        Route::get('integration/suivi', [IntegrationPaieController::class, 'suiviAnnee'])->name('integration.suivi');
        Route::apiResource('integration', IntegrationPaieController::class)->parameters(['integration' => 'id']);

        // États de paie
        Route::get('etats/journal', [EtatsPaieController::class, 'journal'])->name('etats.journal');
        Route::get('etats/recapitulatif', [EtatsPaieController::class, 'recapitulatif'])->name('etats.recapitulatif');
        Route::get('etats/cnss', [EtatsPaieController::class, 'cnss'])->name('etats.cnss');
        Route::get('etats/virement', [EtatsPaieController::class, 'virement'])->name('etats.virement');
        Route::get('etats/salaries/{salarie}/{type}', [EtatsPaieController::class, 'document'])->whereIn('type', ['certificat', 'attestation'])->name('etats.document');

        Route::get('bulletins', [BulletinController::class, 'index'])->name('bulletins.index');
        Route::post('bulletins/calculer', [BulletinController::class, 'calculer'])->name('bulletins.calculer');
        Route::post('bulletins/valider', [BulletinController::class, 'valider'])->name('bulletins.valider');
        Route::get('bulletins/{id}', [BulletinController::class, 'show'])->name('bulletins.show');
        Route::put('bulletins/{id}/elements', [BulletinController::class, 'elements'])->name('bulletins.elements');
        Route::get('bulletins/{id}/pdf', [BulletinController::class, 'pdf'])->name('bulletins.pdf');
        Route::delete('bulletins/{id}', [BulletinController::class, 'destroy'])->name('bulletins.destroy');
    });
});
