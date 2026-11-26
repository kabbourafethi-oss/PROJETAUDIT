<?php

namespace App\Domains\Core\Http\Controllers;

use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

/**
 * Contrôleur CRUD générique pour les référentiels (listes paramétrables).
 *
 * Chaque sous-classe déclare son modèle, ses règles de validation et ses colonnes
 * de recherche / tri / filtre. Les référentiels « par dossier » sont automatiquement
 * filtrés sur l'entreprise du contexte comptable (en-tête X-Entreprise-Id).
 *
 * @template TModel of Model
 */
abstract class ReferentielController
{
    /** Droit requis pour créer / modifier / supprimer (Gate). */
    protected string $droitEcriture = 'gerer-cabinet';

    /** Référentiel rattaché au dossier du contexte comptable. */
    protected bool $parDossier = false;

    /** @var list<string> colonnes de la recherche plein texte */
    protected array $recherche = ['code', 'libelle'];

    /** @var list<string> colonnes triables (la première est le tri par défaut) */
    protected array $tris = ['code', 'libelle'];

    /** @var list<string> colonnes filtrables par égalité (?filtre[col]=val) */
    protected array $filtres = [];

    /** @var list<string> relations chargées */
    protected array $relations = [];

    public function __construct(protected readonly ComptableContext $contexte) {}

    /** @return class-string<TModel> */
    abstract protected function modele(): string;

    /**
     * @param  TModel|null  $existant
     * @return array<string, mixed>
     */
    abstract protected function regles(Request $request, ?Model $existant): array;

    /**
     * Transforme les données validées avant enregistrement.
     *
     * @param  array<string, mixed>  $donnees
     * @param  TModel|null  $existant
     * @return array<string, mixed>
     */
    protected function preparer(array $donnees, ?Model $existant): array
    {
        return $donnees;
    }

    /**
     * Message d'erreur si la suppression est interdite, null sinon.
     *
     * @param  TModel  $modele
     */
    protected function suppressionInterdite(Model $modele): ?string
    {
        return null;
    }

    /**
     * Filtres spécifiques de la liste (au-delà des filtres d'égalité).
     *
     * @param  Builder<TModel>  $query
     */
    protected function filtrerIndex(Builder $query, Request $request): void {}

    /** @return Builder<TModel> */
    protected function requete(): Builder
    {
        $classe = $this->modele();
        $query = $classe::query()->with($this->relations);

        if ($this->parDossier) {
            $query->where((new $classe)->qualifyColumn('entreprise_id'), $this->contexte->entreprise()->id);
        }

        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:'.implode(',', $this->tris)],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:500'],
            'filtre' => ['nullable', 'array'],
        ]);

        $query = $this->requete();

        if ($request->filled('search')) {
            $terme = '%'.$request->string('search')->toString().'%';
            $query->where(function (Builder $q) use ($terme) {
                foreach ($this->recherche as $colonne) {
                    $q->orWhere($colonne, 'like', $terme);
                }
            });
        }

        foreach ((array) $request->input('filtre', []) as $colonne => $valeur) {
            if (in_array($colonne, $this->filtres, true) && $valeur !== null && $valeur !== '') {
                $query->where($colonne, $valeur);
            }
        }

        $this->filtrerIndex($query, $request);

        $query->orderBy($request->input('sort', $this->tris[0]), $request->input('dir', 'asc'));

        $page = $query->paginate($request->integer('per_page', 50));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Model $m) => $this->transformer($m))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->transformer($this->trouver($id))]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize($this->droitEcriture);

        $donnees = $this->preparer($request->validate($this->regles($request, null)), null);

        if ($this->parDossier) {
            $donnees['entreprise_id'] = $this->contexte->entreprise()->id;
        }

        $classe = $this->modele();
        $modele = $classe::create($donnees);

        return response()->json(['data' => $this->transformer($modele->load($this->relations))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize($this->droitEcriture);

        $modele = $this->trouver($id);
        $donnees = $this->preparer($request->validate($this->regles($request, $modele)), $modele);
        $modele->update($donnees);

        return response()->json(['data' => $this->transformer($modele->refresh()->load($this->relations))]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize($this->droitEcriture);

        $modele = $this->trouver($id);

        if ($raison = $this->suppressionInterdite($modele)) {
            throw ValidationException::withMessages(['suppression' => $raison]);
        }

        $modele->delete();

        return response()->json(null, 204);
    }

    /**
     * Règle d'unicité limitée au cabinet (ou au dossier si parDossier).
     *
     * @param  TModel|null  $existant
     */
    protected function unique(string $table, string $colonne, ?Model $existant): Unique
    {
        $regle = Rule::unique($table, $colonne)->ignore($existant?->getKey());

        return $this->parDossier
            ? $regle->where('entreprise_id', $this->contexte->entreprise()->id)
            : $regle->where('cabinet_id', $this->cabinetId());
    }

    protected function cabinetId(): int
    {
        /** @var User $user */
        $user = Auth::user();

        return $user->cabinet_id;
    }

    /** @return TModel */
    protected function trouver(int $id): Model
    {
        return $this->requete()->findOrFail($id);
    }

    /**
     * @param  TModel  $modele
     * @return array<string, mixed>
     */
    protected function transformer(Model $modele): array
    {
        return $modele->toArray();
    }
}
