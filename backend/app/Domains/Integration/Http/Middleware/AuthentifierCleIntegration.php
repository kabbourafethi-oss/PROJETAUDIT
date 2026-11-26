<?php

namespace App\Domains\Integration\Http\Middleware;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Integration\Models\CleIntegration;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API d'intégration : authentification par clé (« Authorization: Bearer cpi_… »).
 * La clé désigne un dossier ; il est transmis au contrôleur dans l'attribut « entreprise_integration ».
 */
class AuthentifierCleIntegration
{
    public function handle(Request $request, Closure $next): Response
    {
        $jeton = (string) $request->bearerToken();
        $cle = $jeton === '' ? null : CleIntegration::withoutGlobalScopes()->where('empreinte', hash('sha256', $jeton))->whereNull('revoquee_le')->first();
        $entreprise = $cle ? Entreprise::withoutGlobalScopes()->find($cle->entreprise_id) : null;
        if ($cle === null || $entreprise === null) {
            return response()->json(['message' => 'Clé d’intégration absente, invalide ou révoquée.'], 401);
        }

        $cle->forceFill(['derniere_utilisation_le' => now()])->save();
        $request->attributes->set('entreprise_integration', $entreprise);

        return $next($request);
    }
}
