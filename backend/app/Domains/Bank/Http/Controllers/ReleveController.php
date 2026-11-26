<?php

namespace App\Domains\Bank\Http\Controllers;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\FormatReleve;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Bank\Models\Releve;
use App\Domains\Bank\Services\ServiceRapprochement;
use App\Domains\Bank\Services\ServiceReleve;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Relevés bancaires : import, lignes, affectation et génération des écritures.
 */
class ReleveController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ServiceReleve $releves,
        private readonly ServiceRapprochement $rapprochement,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $compte = $this->compteBancaire($request->integer('compte_bancaire_id'));

        $releves = Releve::where('compte_bancaire_id', $compte->id)
            ->withCount([
                'lignes as a_traiter' => fn ($q) => $q->where('statut', 'a_traiter'),
                'lignes as rapprochees' => fn ($q) => $q->where('statut', 'rapprochee'),
            ])
            ->orderByDesc('date_fin')->orderByDesc('id')->get();

        return response()->json(['data' => $releves]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $request->validate([
            'compte_bancaire_id' => ['required', 'integer'],
            'format_releve_id' => ['nullable', 'integer'],
            'fichier' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx'],
        ]);

        $compte = $this->compteBancaire($request->integer('compte_bancaire_id'));
        $formatId = $request->integer('format_releve_id') ?: $compte->format_releve_id;
        $format = $formatId ? FormatReleve::find($formatId) : null;
        if (! $format) {
            throw ValidationException::withMessages(['format_releve_id' => 'Choisissez le format du relevé (ou associez un format au compte bancaire).']);
        }

        $fichier = $request->file('fichier');
        /** @var User $user */
        $user = $request->user();
        $releve = $this->releves->importer($compte, $format, (string) $fichier->getRealPath(), $fichier->getClientOriginalName(), $user->id);

        return response()->json(['data' => $releve->fresh()], 201);
    }

    /** Lignes d'un compte bancaire (tous relevés), filtrables par relevé et statut. */
    public function lignes(Request $request): JsonResponse
    {
        $request->validate(['releve_id' => ['nullable', 'integer'], 'statut' => ['nullable', 'in:a_traiter,rapprochee,ignoree']]);
        $compte = $this->compteBancaire($request->integer('compte_bancaire_id'));

        $lignes = LigneReleve::where('compte_bancaire_id', $compte->id)
            ->with(['compte:id,numero,libelle,collectif', 'tiers:id,code,nom'])
            ->when($request->filled('releve_id'), fn ($q) => $q->where('releve_id', $request->integer('releve_id')))
            ->when($request->filled('statut'), fn ($q) => $q->where('statut', $request->string('statut')->toString()))
            ->orderBy('date')->orderBy('id')->limit(3000)->get();

        return response()->json(['data' => $lignes]);
    }

    /** Modifie l'affectation d'une ligne (compte, tiers, libellé) ou l'ignore / la réactive. */
    public function majLigne(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $ligne = $this->ligne($id);
        $entreprise = $this->contexte->entreprise()->id;

        $donnees = $request->validate([
            'compte_id' => ['nullable', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)],
            'tiers_id' => ['nullable', 'integer', Rule::exists('tiers', 'id')->where('entreprise_id', $entreprise)],
            'libelle_ecriture' => ['nullable', 'string', 'max:255'],
            'statut' => ['nullable', 'in:a_traiter,ignoree'],
        ]);

        if ($ligne->statut === 'rapprochee') {
            throw ValidationException::withMessages(['ligne' => 'Ligne déjà rapprochée : déliez-la avant de la modifier.']);
        }
        // Une saisie manuelle détache la ligne de sa règle (elle ne sera plus écrasée)
        if (array_key_exists('compte_id', $donnees)) {
            $donnees['regle_id'] = null;
        }
        $ligne->update($donnees);

        return response()->json(['data' => $ligne->fresh(['compte:id,numero,libelle,collectif', 'tiers:id,code,nom'])]);
    }

    public function appliquerRegles(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $compte = $this->compteBancaire($request->integer('compte_bancaire_id'));
        $lignes = LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'a_traiter')->whereNull('ecriture_id')->get()->all();

        return response()->json(['data' => ['affectees' => $this->releves->appliquerRegles($compte, $lignes)]]);
    }

    public function genererEcritures(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $donnees = $request->validate(['compte_bancaire_id' => ['required', 'integer'], 'ids' => ['required', 'array', 'min:1', 'max:1000'], 'ids.*' => ['integer']]);
        $compte = $this->compteBancaire((int) $donnees['compte_bancaire_id']);
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->rapprochement->genererEcritures($compte, array_map('intval', $donnees['ids']), $user->id)]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $releve = Releve::where('entreprise_id', $this->contexte->entreprise()->id)->findOrFail($id);
        if ($releve->lignes()->where('statut', 'rapprochee')->exists()) {
            throw ValidationException::withMessages(['releve' => 'Ce relevé contient des lignes rapprochées : déliez-les avant de le supprimer.']);
        }
        $releve->delete();

        return response()->json(null, 204);
    }

    private function compteBancaire(int $id): CompteBancaire
    {
        return CompteBancaire::where('entreprise_id', $this->contexte->entreprise()->id)->findOrFail($id);
    }

    private function ligne(int $id): LigneReleve
    {
        $comptes = CompteBancaire::where('entreprise_id', $this->contexte->entreprise()->id)->pluck('id');

        return LigneReleve::whereIn('compte_bancaire_id', $comptes)->findOrFail($id);
    }
}
