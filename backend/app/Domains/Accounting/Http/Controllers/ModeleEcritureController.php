<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Enums\FormuleModele;
use App\Domains\Accounting\Enums\SensCompte;
use App\Domains\Accounting\Models\ModeleEcriture;
use App\Domains\Accounting\Services\GenerateurModele;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Modèles d'écriture du dossier (lignes à formules) et génération à partir d'un TTC.
 */
class ModeleEcritureController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function index(): JsonResponse
    {
        $modeles = ModeleEcriture::duDossier($this->contexte->entreprise()->id)
            ->with(['journal:id,code,libelle', 'lignes.compte:id,numero,libelle,collectif'])
            ->orderBy('code')
            ->get();

        return response()->json(['data' => $modeles]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $modele = DB::transaction(function () use ($request) {
            $donnees = $this->valider($request, null);
            $modele = ModeleEcriture::create(collect($donnees)->except('lignes')->all() + ['entreprise_id' => $this->contexte->entreprise()->id]);
            $this->enregistrerLignes($modele, $donnees['lignes']);

            return $modele;
        });

        return response()->json(['data' => $modele->load(['journal:id,code,libelle', 'lignes.compte:id,numero,libelle,collectif'])], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $modele = $this->trouver($id);
        DB::transaction(function () use ($request, $modele) {
            $donnees = $this->valider($request, $modele);
            $modele->update(collect($donnees)->except('lignes')->all());
            $modele->lignes()->delete();
            $this->enregistrerLignes($modele, $donnees['lignes']);
        });

        return response()->json(['data' => $modele->refresh()->load(['journal:id,code,libelle', 'lignes.compte:id,numero,libelle,collectif'])]);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $this->trouver($id)->delete();

        return response()->json(null, 204);
    }

    /**
     * « Enregistrer comme modèle » depuis la saisie : chaque ligne de la pièce devient une ligne
     * « prorata » dont le coefficient est sa part du total débit. Le modèle se rappelle ensuite
     * avec un nouveau montant total.
     */
    public function depuisPiece(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $entreprise = $this->contexte->entreprise()->id;

        $donnees = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('modeles_ecriture', 'code')->where('entreprise_id', $entreprise)],
            'libelle' => ['required', 'string', 'max:255'],
            'journal_id' => ['nullable', 'integer', Rule::exists('journaux', 'id')->where('entreprise_id', $entreprise)],
            'lignes' => ['required', 'array', 'min:2', 'max:20'],
            'lignes.*.compte_id' => ['required', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)],
            'lignes.*.debit' => ['nullable', 'string', 'max:20'],
            'lignes.*.credit' => ['nullable', 'string', 'max:20'],
            'lignes.*.libelle' => ['nullable', 'string', 'max:255'],
        ]);

        $montants = array_map(fn (array $l) => [Montant::de($l['debit'] ?? null), Montant::de($l['credit'] ?? null)], $donnees['lignes']);
        $total = array_reduce($montants, fn (BigDecimal $acc, array $m) => $acc->plus($m[0]), BigDecimal::zero());
        $totalCredit = array_reduce($montants, fn (BigDecimal $acc, array $m) => $acc->plus($m[1]), BigDecimal::zero());
        if (! $total->isPositive() || ! $total->isEqualTo($totalCredit)) {
            throw ValidationException::withMessages(['lignes' => 'La pièce doit être équilibrée et non nulle pour servir de modèle.']);
        }

        $modele = DB::transaction(function () use ($donnees, $montants, $total, $entreprise) {
            $modele = ModeleEcriture::create([
                'code' => $donnees['code'], 'libelle' => $donnees['libelle'], 'journal_id' => $donnees['journal_id'] ?? null, 'entreprise_id' => $entreprise,
            ]);
            $lignes = [];
            foreach ($donnees['lignes'] as $i => $l) {
                [$debit, $credit] = $montants[$i];
                $montant = $debit->isPositive() ? $debit : $credit;
                if ($montant->isZero()) {
                    continue;
                }
                $lignes[] = [
                    'compte_id' => (int) $l['compte_id'],
                    'sens' => $debit->isPositive() ? SensCompte::Debit->value : SensCompte::Credit->value,
                    'formule' => FormuleModele::Prorata->value,
                    'coefficient' => (string) $montant->dividedBy($total, 8, RoundingMode::HalfUp),
                    'libelle' => $l['libelle'] ?? null,
                ];
            }
            $this->enregistrerLignes($modele, $lignes);

            return $modele;
        });

        return response()->json(['data' => $modele->load(['journal:id,code,libelle', 'lignes.compte:id,numero,libelle,collectif'])], 201);
    }

    /** Calcule les lignes d'écriture (sans enregistrer) : la saisie les reprend dans la grille. */
    public function generer(Request $request, int $id, GenerateurModele $generateur): JsonResponse
    {
        $donnees = $request->validate([
            'ttc' => ['required', 'string', 'max:20'],
            'date' => ['required', 'date'],
            'tiers_id' => ['nullable', 'integer', Rule::exists('tiers', 'id')->where('entreprise_id', $this->contexte->entreprise()->id)],
            'libelle' => ['nullable', 'string', 'max:255'],
        ]);

        $modele = $this->trouver($id);

        return response()->json(['data' => [
            'journal_id' => $modele->journal_id,
            'lignes' => $generateur->generer($modele, $donnees['ttc'], $donnees['date'], $donnees['tiers_id'] ?? null, $donnees['libelle'] ?? null),
        ]]);
    }

    /** @return array<string, mixed> */
    private function valider(Request $request, ?ModeleEcriture $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('modeles_ecriture', 'code')->where('entreprise_id', $entreprise)->ignore($existant?->id)],
            'libelle' => ['required', 'string', 'max:255'],
            'journal_id' => ['nullable', 'integer', Rule::exists('journaux', 'id')->where('entreprise_id', $entreprise)],
            'lignes' => ['required', 'array', 'min:2', 'max:20'],
            'lignes.*.compte_id' => ['required', 'integer', Rule::exists('plan_comptable', 'id')->where('entreprise_id', $entreprise)],
            'lignes.*.sens' => ['required', Rule::enum(SensCompte::class)],
            'lignes.*.formule' => ['required', Rule::enum(FormuleModele::class)],
            'lignes.*.coefficient' => ['nullable', 'required_if:lignes.*.formule,prorata', 'numeric', 'gt:0', 'lte:1'],
            'lignes.*.taux_taxe_code' => ['nullable', 'string', 'max:20'],
            'lignes.*.libelle' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /** @param list<array<string, mixed>> $lignes */
    private function enregistrerLignes(ModeleEcriture $modele, array $lignes): void
    {
        foreach ($lignes as $i => $l) {
            $modele->lignes()->create($l + ['ordre' => $i + 1]);
        }
    }

    private function trouver(int $id): ModeleEcriture
    {
        return ModeleEcriture::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
    }
}
