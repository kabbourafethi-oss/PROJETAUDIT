<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Actions\CreerExercice;
use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Enums\StatutPeriode;
use App\Domains\Core\Http\Resources\ExerciceResource;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Exercices d'une entreprise et leurs périodes.
 */
class ExerciceController
{
    public function store(Request $request, Entreprise $entreprise, CreerExercice $action): JsonResponse
    {
        Gate::authorize('gerer-cabinet');

        $donnees = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after:date_debut'],
        ]);

        $exercice = $action->executer($entreprise, $donnees['code'], Carbon::parse($donnees['date_debut']), Carbon::parse($donnees['date_fin']));

        return (new ExerciceResource($exercice))->response()->setStatusCode(201);
    }

    public function periodes(Request $request, Exercice $exercice): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($exercice->entreprise->estAccessiblePar($user), 403);

        return response()->json([
            'data' => $exercice->periodes->map(fn ($p) => [
                'id' => $p->id,
                'numero' => $p->numero,
                'date_debut' => $p->date_debut->toDateString(),
                'date_fin' => $p->date_fin->toDateString(),
                'statut' => $p->statut->value,
            ]),
        ]);
    }

    /**
     * Supprime un exercice ouvert, s'il est le dernier et qu'aucune période n'est verrouillée.
     */
    public function destroy(Exercice $exercice): JsonResponse
    {
        Gate::authorize('gerer-cabinet');

        if ($exercice->statut !== StatutExercice::Ouvert) {
            throw ValidationException::withMessages(['exercice' => 'Un exercice clôturé ne peut pas être supprimé.']);
        }
        if (Exercice::where('exercice_precedent_id', $exercice->id)->exists()) {
            throw ValidationException::withMessages(['exercice' => "Supprimez d'abord l'exercice suivant."]);
        }
        if (Ecriture::where('exercice_id', $exercice->id)->exists()) {
            throw ValidationException::withMessages(['exercice' => 'Cet exercice contient des écritures.']);
        }
        if ($exercice->periodes()->where('statut', '!=', StatutPeriode::Ouverte->value)->exists()) {
            throw ValidationException::withMessages(['exercice' => 'Cet exercice contient des périodes verrouillées.']);
        }

        $exercice->delete();

        return response()->json(null, 204);
    }
}
