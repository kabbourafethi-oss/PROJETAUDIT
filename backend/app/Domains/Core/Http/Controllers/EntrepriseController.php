<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Accounting\Actions\AppliquerModeles;
use App\Domains\Core\Actions\CreerDossier;
use App\Domains\Core\Http\Requests\EntrepriseRequest;
use App\Domains\Core\Http\Resources\EntrepriseResource;
use App\Domains\Core\Http\Resources\ExerciceResource;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Dossiers (entreprises) du cabinet.
 */
class EntrepriseController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'statut' => ['nullable', 'in:actif,archive'],
            'sort' => ['nullable', 'in:code,raison_sociale,ville'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $entreprises = Entreprise::query()
            ->accessiblesPar($user)
            ->with(['formeJuridique:id,code,libelle', 'activite:id,code,libelle'])
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $terme = '%'.$request->string('search')->toString().'%';
                $q->where(fn (Builder $w) => $w
                    ->where('raison_sociale', 'like', $terme)
                    ->orWhere('nom_commercial', 'like', $terme)
                    ->orWhere('code', 'like', $terme)
                    ->orWhere('matricule_fiscal', 'like', $terme));
            })
            ->when($request->filled('statut'), fn (Builder $q) => $q->where('statut', $request->string('statut')->toString()))
            ->orderBy($request->input('sort', 'raison_sociale'), $request->input('dir', 'asc'))
            ->paginate($request->integer('per_page', 50));

        return EntrepriseResource::collection($entreprises);
    }

    public function show(Request $request, Entreprise $entreprise): EntrepriseResource
    {
        $this->verifierAcces($request, $entreprise);

        return new EntrepriseResource($entreprise->load(['formeJuridique', 'activite', 'collaborateurs', 'exercices']));
    }

    public function store(EntrepriseRequest $request, CreerDossier $creerDossier): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{code: string, date_debut: string, date_fin: string} $exercice */
        $exercice = $request->validated('exercice');

        $entreprise = $creerDossier->executer(
            $user->cabinet,
            $request->attributsEntreprise(),
            $exercice,
            $request->boolean('appliquer_modeles', true),
            array_map('intval', (array) $request->validated('collaborateurs', [])),
        );

        return (new EntrepriseResource($entreprise->load(['collaborateurs', 'exercices'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(EntrepriseRequest $request, Entreprise $entreprise): EntrepriseResource
    {
        $entreprise->update($request->attributsEntreprise());

        if ($request->has('collaborateurs')) {
            $entreprise->collaborateurs()->sync(array_map('intval', (array) $request->validated('collaborateurs')));
        }

        return new EntrepriseResource($entreprise->load(['collaborateurs', 'exercices']));
    }

    /** Suppression logique (le dossier reste restaurable). */
    public function destroy(Entreprise $entreprise): JsonResponse
    {
        Gate::authorize('gerer-cabinet');

        $entreprise->delete();

        return response()->json(null, 204);
    }

    public function exercices(Request $request, Entreprise $entreprise): AnonymousResourceCollection
    {
        $this->verifierAcces($request, $entreprise);

        return ExerciceResource::collection(
            $entreprise->exercices()->orderByDesc('date_debut')->get()
        );
    }

    /** Copie (à nouveau) les modèles du cabinet : ajoute uniquement ce qui manque. */
    public function appliquerModeles(Entreprise $entreprise, AppliquerModeles $action): JsonResponse
    {
        Gate::authorize('gerer-cabinet');

        return response()->json(['data' => $action->executer($entreprise)]);
    }

    private function verifierAcces(Request $request, Entreprise $entreprise): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($entreprise->estAccessiblePar($user), 403, 'Ce dossier ne vous est pas affecté.');
    }
}
