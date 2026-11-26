<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Actions\ContrepasserEcriture;
use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Actions\ValiderEcritures;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Http\Resources\EcritureResource;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Écritures du dossier et de l'exercice en cours (contexte requis).
 */
class EcritureController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'journal_id' => ['nullable', 'integer'],
            'statut' => ['nullable', 'in:brouillard,validee'],
            'source' => ['nullable', Rule::enum(SourceEcriture::class)],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:date,numero_piece,libelle'],
            'dir' => ['nullable', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'avec_lignes' => ['nullable', 'boolean'],
        ]);

        $ecritures = $this->requete()
            ->with('journal:id,code,libelle,type')
            ->withSum('lignes', 'debit')
            // Volet « Dernières écritures » (présentation Kompta) : chaque pièce avec ses lignes
            ->when($request->boolean('avec_lignes'), fn (Builder $q) => $q->with(['lignes.compte:id,numero,libelle,collectif', 'lignes.tiers:id,code,nom', 'lignes.operationTresorerie:id,code,libelle']))
            ->when($request->filled('journal_id'), fn (Builder $q) => $q->where('journal_id', $request->integer('journal_id')))
            ->when($request->filled('statut'), fn (Builder $q) => $q->where('statut', $request->string('statut')->toString()))
            ->when($request->filled('source'), fn (Builder $q) => $q->where('source', $request->string('source')->toString()))
            ->when($request->filled('du'), fn (Builder $q) => $q->whereDate('date', '>=', $request->string('du')->toString()))
            ->when($request->filled('au'), fn (Builder $q) => $q->whereDate('date', '<=', $request->string('au')->toString()))
            ->when($request->filled('search'), function (Builder $q) use ($request) {
                $terme = $request->string('search')->toString();
                $q->where(fn (Builder $w) => $w->where('libelle', 'like', "%{$terme}%")
                    ->orWhere('reference', 'like', "%{$terme}%")
                    ->when(ctype_digit($terme), fn (Builder $x) => $x->orWhere('numero_piece', (int) $terme)));
            })
            ->orderBy($request->input('sort', 'date'), $request->input('dir', 'desc'))
            ->orderBy('numero_piece', $request->input('dir', 'desc'))
            ->paginate($request->integer('per_page', 50));

        return EcritureResource::collection($ecritures);
    }

    /**
     * « Mvt » de l'écran de saisie (Kompta) : numéro que recevra la prochaine pièce du journal
     * pour le mois choisi (numérotation mensuelle) ou pour l'exercice (numérotation annuelle).
     */
    public function prochainNumero(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'journal_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
        ]);
        // Journal du dossier ouvert uniquement (cloisonnement)
        $journal = Journal::query()->duDossier($this->contexte->entreprise()->id)->findOrFail($donnees['journal_id']);
        $mois = $journal->numerotation === 'mensuelle' ? (int) date('n', (int) strtotime($donnees['date'])) : 0;
        $max = $this->requete()
            ->where('journal_id', $journal->id)
            ->where('mois_numerotation', $mois)
            ->max('numero_piece');

        return response()->json(['data' => [
            'numero_piece' => ((int) $max) + 1,
            'mois_numerotation' => $mois,
            'numerotation' => $journal->numerotation,
        ]]);
    }

    public function show(int $id): EcritureResource
    {
        return new EcritureResource($this->trouver($id)->load(['journal', 'lignes.compte', 'lignes.tiers']));
    }

    public function store(Request $request, EnregistrerEcriture $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $ecriture = $action->executer(
            $this->contexte->exercice(),
            $this->donneesValidees($request),
            null,
            $request->filled('source') && $request->input('source') === 'modele' ? SourceEcriture::Modele : SourceEcriture::Manuelle,
            $this->utilisateur($request)->id,
        );

        return (new EcritureResource($ecriture->load(['journal', 'lignes.compte', 'lignes.tiers'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id, EnregistrerEcriture $action): EcritureResource
    {
        Gate::authorize('ecrire-dossier');

        $ecriture = $action->executer($this->contexte->exercice(), $this->donneesValidees($request), $this->trouver($id));

        return new EcritureResource($ecriture->load(['journal', 'lignes.compte', 'lignes.tiers']));
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $ecriture = $this->trouver($id);
        if ($ecriture->estValidee()) {
            throw ValidationException::withMessages(['ecriture' => 'Une écriture validée ne peut pas être supprimée : contrepassez-la.']);
        }
        $ecriture->delete();

        return response()->json(null, 204);
    }

    /** Validation en masse (brouillard → validée, irréversible). */
    public function valider(Request $request, ValiderEcritures $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $ids = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['integer']])['ids'];
        $n = $action->executer($this->contexte->entreprise()->id, array_map('intval', $ids), $this->utilisateur($request)->id);

        return response()->json(['data' => ['validees' => $n]]);
    }

    public function contrepasser(Request $request, int $id, ContrepasserEcriture $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $date = $request->validate(['date' => ['required', 'date']])['date'];
        $inverse = $action->executer($this->trouver($id), $this->contexte->exercice(), $date, $this->utilisateur($request)->id);

        return (new EcritureResource($inverse->load(['journal', 'lignes.compte', 'lignes.tiers'])))->response()->setStatusCode(201);
    }

    /** @return array{journal_id: int, date: string, libelle: string, reference?: ?string, date_operation?: ?string, document_id?: ?int, lignes: list<array<string, mixed>>} */
    private function donneesValidees(Request $request): array
    {
        /** @var array{journal_id: int, date: string, libelle: string, reference?: ?string, date_operation?: ?string, document_id?: ?int, lignes: list<array<string, mixed>>} $donnees */
        $donnees = $request->validate([
            'journal_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'libelle' => ['required', 'string', 'max:255'],
            // N° de document obligatoire en saisie (comme dans Kompta)
            'reference' => ['required', 'string', 'max:50'],
            'date_operation' => ['nullable', 'date'],
            'source' => ['nullable', Rule::in(['manuelle', 'modele'])],
            'lignes' => ['required', 'array', 'min:2', 'max:500'],
            'lignes.*.compte_id' => ['nullable', 'integer'],
            'lignes.*.tiers_id' => ['nullable', 'integer'],
            'lignes.*.libelle' => ['nullable', 'string', 'max:255'],
            'lignes.*.debit' => ['nullable'],
            'lignes.*.credit' => ['nullable'],
            'lignes.*.echeance' => ['nullable', 'date'],
            'lignes.*.taux_taxe_id' => ['nullable', 'integer'],
            'lignes.*.operation_tresorerie_id' => ['nullable', 'integer'],
            'document_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        return $donnees;
    }

    /** @return Builder<Ecriture> */
    private function requete(): Builder
    {
        return Ecriture::query()
            ->where('entreprise_id', $this->contexte->entreprise()->id)
            ->where('exercice_id', $this->contexte->exercice()->id);
    }

    private function trouver(int $id): Ecriture
    {
        return $this->requete()->findOrFail($id);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
