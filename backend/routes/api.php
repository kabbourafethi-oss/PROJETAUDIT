<?php

use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok', 'app' => config('app.name')]);

// API versionnée : un fichier par domaine dans routes/api/v1/
Route::prefix('v1')->group(function () {
    require __DIR__.'/api/v1/core.php';
    require __DIR__.'/api/v1/accounting.php';
    require __DIR__.'/api/v1/bank.php';
    require __DIR__.'/api/v1/dashboard.php';
    require __DIR__.'/api/v1/assets.php';
    require __DIR__.'/api/v1/payroll.php';
    require __DIR__.'/api/v1/tax.php';
    require __DIR__.'/api/v1/documents.php';
    require __DIR__.'/api/v1/control.php';
    require __DIR__.'/api/v1/integration.php';
    require __DIR__.'/api/v1/taches.php';
});
