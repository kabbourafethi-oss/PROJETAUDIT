<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Http\Resources\EntrepriseResource;
use App\Domains\Core\Http\Resources\ExerciceResource;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Http\JsonResponse;

/**
 * Renvoie le contexte comptable validé (sert de contrôle côté SPA).
 */
class ContexteController
{
    public function show(ComptableContext $contexte): JsonResponse
    {
        return response()->json([
            'entreprise' => new EntrepriseResource($contexte->entreprise()),
            'exercice' => new ExerciceResource($contexte->exercice()),
        ]);
    }
}
