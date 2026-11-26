<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Services\EtatsFinanciers\Plages;
use App\Domains\Core\Data\ModelesEtatsSce;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modèles d'états financiers du cabinet (Modèle configuration → Modèle bilan / état de résultat / flux).
 */
class ModeleEtatController
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => ModeleEtat::with('rubriques')->orderBy('id')->get()]);
    }

    /** Remplace les rubriques d'un modèle (plages et formules vérifiées). */
    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $modele = ModeleEtat::findOrFail($id);

        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:255'],
            'comptes_tresorerie' => ['nullable', 'string', 'max:255'],
            'rubriques' => ['required', 'array', 'min:1', 'max:200'],
            'rubriques.*.code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_]+$/', 'distinct:ignore_case'],
            'rubriques.*.libelle' => ['required', 'string', 'max:255'],
            'rubriques.*.niveau' => ['required', 'integer', 'between:0,2'],
            'rubriques.*.type' => ['required', Rule::in(['titre', 'solde', 'mouvement', 'variation', 'tresorerie', 'tresorerie_debut', 'tresorerie_fin', 'total'])],
            'rubriques.*.sens' => ['required', 'in:debit,credit'],
            'rubriques.*.plages' => ['nullable', 'string', 'max:255'],
            'rubriques.*.formule' => ['nullable', 'string', 'max:255'],
            'rubriques.*.note' => ['nullable', 'string', 'max:10'],
            'rubriques.*.gras' => ['boolean'],
        ]);

        // Vérification syntaxique et des références de formules
        $codes = array_map(fn ($r) => strtoupper($r['code']), $donnees['rubriques']);
        $erreurs = [];
        try {
            Plages::analyser($donnees['comptes_tresorerie'] ?? null);
        } catch (\InvalidArgumentException $e) {
            $erreurs['comptes_tresorerie'] = $e->getMessage();
        }
        foreach ($donnees['rubriques'] as $i => $r) {
            try {
                if ($r['type'] === 'total') {
                    foreach (Plages::formule($r['formule'] ?? '') as [, $ref]) {
                        if (! in_array($ref, $codes, true)) {
                            throw new \InvalidArgumentException("La formule référence une rubrique inconnue : {$ref}.");
                        }
                    }
                } elseif (in_array($r['type'], ['solde', 'mouvement', 'variation', 'tresorerie'], true)) {
                    if (Plages::analyser($r['plages'] ?? null) === []) {
                        throw new \InvalidArgumentException('Indiquez au moins une plage de comptes.');
                    }
                }
            } catch (\InvalidArgumentException $e) {
                $erreurs["rubriques.$i.".($r['type'] === 'total' ? 'formule' : 'plages')] = $e->getMessage();
            }
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        DB::transaction(function () use ($modele, $donnees) {
            $modele->update(['libelle' => $donnees['libelle'], 'comptes_tresorerie' => $donnees['comptes_tresorerie'] ?? null]);
            $modele->rubriques()->delete();
            foreach (array_values($donnees['rubriques']) as $i => $r) {
                $modele->rubriques()->create($r + ['ordre' => $i + 1, 'gras' => (bool) ($r['gras'] ?? false)]);
            }
        });

        return response()->json(['data' => $modele->load('rubriques')]);
    }

    /** Remet le modèle à sa version SCE par défaut. */
    public function reinitialiser(int $id): JsonResponse
    {
        Gate::authorize('gerer-cabinet');
        $modele = ModeleEtat::findOrFail($id);
        $defaut = collect(ModelesEtatsSce::modeles())->firstWhere('code', $modele->code)
            ?? throw ValidationException::withMessages(['modele' => 'Aucun modèle par défaut pour ce code.']);

        DB::transaction(function () use ($modele, $defaut) {
            $modele->update(collect($defaut)->except(['rubriques', 'code'])->all());
            $modele->rubriques()->delete();
            $modele->rubriques()->createMany($defaut['rubriques']);
        });

        return response()->json(['data' => $modele->load('rubriques')]);
    }
}
