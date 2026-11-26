<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Jobs\ImporterEcrituresJob;
use App\Domains\Accounting\Models\Import;
use App\Domains\Accounting\Services\ImportEcritures;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Import d'écritures : 1) lecture des en-têtes, 2) analyse avec mapping, 3) confirmation (job).
 */
class ImportController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ImportEcritures $service,
    ) {}

    /** Téléverse le fichier et renvoie ses en-têtes pour le mapping. */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $request->validate(['fichier' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx']]);
        $fichier = $request->file('fichier');
        $extension = strtolower($fichier->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $chemin = $fichier->storeAs('imports/'.$this->contexte->entreprise()->id, uniqid('import_').'.'.$extension);

        /** @var User $user */
        $user = $request->user();

        $import = Import::create([
            'entreprise_id' => $this->contexte->entreprise()->id,
            'exercice_id' => $this->contexte->exercice()->id,
            'user_id' => $user->id,
            'type' => 'ecritures',
            'fichier_nom' => $fichier->getClientOriginalName(),
            'fichier_chemin' => (string) $chemin,
            'mapping' => [],
            'statut' => 'televerse',
        ]);

        $lecture = $this->service->lire($fichier->getRealPath(), $extension);

        return response()->json(['data' => $this->format($import) + [
            'entetes' => $lecture['entetes'],
            'exemple' => array_slice($lecture['lignes'], 0, 5),
            'champs' => ImportEcritures::CHAMPS,
        ]], 201);
    }

    /** Analyse avec le mapping choisi : erreurs ligne par ligne + aperçu. */
    public function analyser(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $mapping = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string', 'max:100'],
        ])['mapping'];

        $import = $this->trouver($id);
        $import->update(['mapping' => array_intersect_key(array_filter($mapping, fn ($v) => $v !== null), array_flip(ImportEcritures::CHAMPS))]);

        return response()->json(['data' => $this->format($this->service->analyser($import))]);
    }

    /** Lance l'import (au brouillard) si l'analyse n'a relevé aucune erreur. */
    public function confirmer(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $import = $this->trouver($id);
        if ($import->statut !== 'pret') {
            throw ValidationException::withMessages(['import' => "Corrigez les erreurs et relancez l'analyse avant d'importer."]);
        }

        $import->update(['statut' => 'en_file']);
        ImporterEcrituresJob::dispatch($import->id);

        return response()->json(['data' => $this->format($import->refresh())], 202);
    }

    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => $this->format($this->trouver($id))]);
    }

    private function trouver(int $id): Import
    {
        return Import::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function format(Import $i): array
    {
        return $i->only(['id', 'fichier_nom', 'statut', 'mapping', 'nb_lignes', 'nb_erreurs', 'nb_ecritures', 'rapport']);
    }
}
