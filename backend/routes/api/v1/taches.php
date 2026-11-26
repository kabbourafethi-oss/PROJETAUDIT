<?php

use App\Domains\Taches\Http\Controllers\TacheController;
use Illuminate\Support\Facades\Route;

// Tâches du cabinet (phase 12a)
Route::middleware('auth:sanctum')->prefix('taches')->name('taches.')->group(function () {
    Route::get('/', [TacheController::class, 'index'])->name('index');
    Route::get('resume', [TacheController::class, 'resumeTableau'])->name('resume');
    Route::post('/', [TacheController::class, 'store'])->name('store');
    Route::post('depuis-controle', [TacheController::class, 'depuisControle'])->name('depuis-controle');
    Route::get('{id}', [TacheController::class, 'show'])->whereNumber('id')->name('show');
    Route::put('{id}', [TacheController::class, 'update'])->whereNumber('id')->name('update');
    Route::delete('{id}', [TacheController::class, 'destroy'])->whereNumber('id')->name('destroy');
    Route::post('{id}/commentaires', [TacheController::class, 'commenter'])->whereNumber('id')->name('commenter');
});
