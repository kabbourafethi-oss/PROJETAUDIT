<?php

use Illuminate\Support\Facades\Route;

/*
 * Interface React servie par Laravel quand elle est construite dans public/ (image Docker de
 * démonstration) : toute adresse qui n'est ni l'API ni Sanctum renvoie index.html, le routeur
 * React prend le relais. En développement, l'interface tourne sur Vite (localhost:5173).
 */
Route::get('/{chemin?}', function () {
    $spa = public_path('index.html');

    return is_file($spa) ? response()->file($spa, ['Cache-Control' => 'no-cache']) : view('welcome');
})->where('chemin', '^(?!api/|sanctum/|up$).*$');
