<?php

namespace App\Domains\Core\Http\Middleware;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Résout le contexte comptable à partir des en-têtes X-Entreprise-Id et X-Exercice-Id.
 *
 * Usage dans les routes :
 *  - 'contexte'         : contexte facultatif (validé s'il est fourni) ;
 *  - 'contexte:requis'  : entreprise ET exercice obligatoires (réponse 428 sinon) ;
 *  - 'contexte:entreprise' : entreprise obligatoire, exercice facultatif (référentiels du dossier).
 */
class ResolveComptableContext
{
    public const HEADER_ENTREPRISE = 'X-Entreprise-Id';

    public const HEADER_EXERCICE = 'X-Exercice-Id';

    public function __construct(private readonly ComptableContext $contexte) {}

    public function handle(Request $request, Closure $next, string $mode = 'optionnel'): Response
    {
        $entrepriseId = $request->header(self::HEADER_ENTREPRISE);
        $exerciceId = $request->header(self::HEADER_EXERCICE);

        if (blank($entrepriseId)) {
            return in_array($mode, ['requis', 'entreprise'], true) ? $this->contexteRequis() : $next($request);
        }

        /** @var User $user */
        $user = $request->user();

        // Le CabinetScope garantit qu'une entreprise d'un autre cabinet est introuvable.
        $entreprise = ctype_digit((string) $entrepriseId) ? Entreprise::find((int) $entrepriseId) : null;

        if ($entreprise === null || ! $entreprise->estAccessiblePar($user)) {
            return $this->erreur(403, 'DOSSIER_INACCESSIBLE', 'Ce dossier est introuvable ou ne vous est pas affecté.');
        }

        $exercice = null;
        if (! blank($exerciceId)) {
            $exercice = ctype_digit((string) $exerciceId)
                ? Exercice::where('entreprise_id', $entreprise->id)->find((int) $exerciceId)
                : null;

            if ($exercice === null) {
                return $this->erreur(422, 'EXERCICE_INVALIDE', "L'exercice sélectionné n'appartient pas à cette entreprise.");
            }
        } elseif ($mode === 'requis') {
            return $this->contexteRequis();
        }

        $this->contexte->definir($entreprise, $exercice);

        return $next($request);
    }

    private function contexteRequis(): JsonResponse
    {
        return $this->erreur(428, 'CONTEXTE_REQUIS', 'Sélectionnez une entreprise et un exercice.');
    }

    private function erreur(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code], $status);
    }
}
