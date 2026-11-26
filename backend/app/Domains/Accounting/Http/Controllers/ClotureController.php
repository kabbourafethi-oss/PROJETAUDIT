<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Actions\CloturerExercice;
use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Enums\StatutPeriode;
use App\Domains\Core\Models\Periode;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Gestion des journaux : verrouillage des périodes, clôture et réouverture de l'exercice en cours.
 */
class ClotureController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly CloturerExercice $cloture,
    ) {}

    public function etat(): JsonResponse
    {
        $exercice = $this->contexte->exercice();

        return response()->json(['data' => [
            'controles' => $this->cloture->controles($exercice),
            'periodes' => $exercice->periodes()->get()->map(fn (Periode $p) => [
                'id' => $p->id, 'numero' => $p->numero, 'date_debut' => $p->date_debut->toDateString(), 'date_fin' => $p->date_fin->toDateString(), 'statut' => $p->statut->value,
            ]),
        ]]);
    }

    /** Verrouille ou rouvre une période de l'exercice en cours. */
    public function periode(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $statut = $request->validate(['statut' => ['required', 'in:ouverte,verrouillee']])['statut'];
        $exercice = $this->contexte->exercice();
        $periode = $exercice->periodes()->findOrFail($id);

        if ($exercice->statut !== StatutExercice::Ouvert) {
            throw ValidationException::withMessages(['periode' => "L'exercice est clôturé : rouvrez-le pour modifier ses périodes."]);
        }
        if ($statut === StatutPeriode::Ouverte->value) {
            Gate::authorize('gerer-cabinet');   // rouvrir une période verrouillée : admin / expert
        }
        $periode->update(['statut' => $statut]);

        return response()->json(['data' => ['id' => $periode->id, 'statut' => $statut]]);
    }

    public function cloturer(Request $request): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->cloture->executer($this->contexte->exercice(), $user->id)]);
    }

    public function rouvrir(): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $this->cloture->rouvrir($this->contexte->exercice());

        return response()->json(['data' => ['ok' => true]]);
    }
}
