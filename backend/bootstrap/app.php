<?php

use App\Domains\Core\Http\Middleware\CloisonnementClient;
use App\Domains\Core\Http\Middleware\ResolveComptableContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Authentification SPA par cookie (Sanctum) pour le front React.
        $middleware->statefulApi();

        // Hébergement derrière un proxy HTTPS (Railway…) : schéma et adresse du client d'origine
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'contexte' => ResolveComptableContext::class,
        ]);

        // Portail client : un compte client n'accède qu'au portail et à ses notifications.
        $middleware->appendToGroup('api', CloisonnementClient::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
