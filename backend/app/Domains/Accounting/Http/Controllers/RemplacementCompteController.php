<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Actions\RemplacerCompte;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Remplacement d'un compte par un autre sur une période (prévisualisation puis exécution).
 */
class RemplacementCompteController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly RemplacerCompte $action,
    ) {}

    public function apercu(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->action->apercu($this->contexte->exercice(), $this->valider($request))]);
    }

    public function executer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        return response()->json(['data' => ['lignes_modifiees' => $this->action->executer($this->contexte->exercice(), $this->valider($request))]]);
    }

    /** Reclassement par écriture (lignes validées), au brouillard dans le journal choisi. */
    public function reclasser(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $p = $this->valider($request) + $request->validate([
            'journal_reclassement_id' => ['required', 'integer'],
            'date_piece' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:50'],
        ]);
        /** @var User $user */
        $user = $request->user();

        $ecriture = $this->action->reclasser($this->contexte->exercice(), $p, $user->id);

        return response()->json(['data' => ['ecriture_id' => $ecriture->id, 'numero_piece' => $ecriture->numero_piece]], 201);
    }

    /** @return array{ancien_compte_id: int, nouveau_compte_id: int, du: string, au: string, journal_id?: int|null} */
    private function valider(Request $request): array
    {
        /** @var array{ancien_compte_id: int, nouveau_compte_id: int, du: string, au: string, journal_id?: int|null} $p */
        $p = $request->validate([
            'ancien_compte_id' => ['required', 'integer'],
            'nouveau_compte_id' => ['required', 'integer'],
            'du' => ['required', 'date'],
            'au' => ['required', 'date', 'after_or_equal:du'],
            'journal_id' => ['nullable', 'integer'],
        ]);

        return $p;
    }
}
