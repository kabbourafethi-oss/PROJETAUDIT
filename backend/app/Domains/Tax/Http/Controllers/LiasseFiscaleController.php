<?php

namespace App\Domains\Tax\Http\Controllers;

use App\Domains\Accounting\Services\EtatsFinanciers\Plages;
use App\Domains\Core\Support\ComptableContext;
use App\Domains\Tax\Data\LiasseFiscaleParDefaut;
use App\Domains\Tax\Models\LiasseFiscale;
use App\Domains\Tax\Models\LigneLiasse;
use App\Domains\Tax\Models\SaisieLiasse;
use App\Domains\Tax\Services\CalculLiasse;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Liasse fiscale de l'exercice du contexte : saisie et calcul, contrôle de cohérence,
 * validation, export ; paramétrage des lignes (plages de comptes, formules).
 */
class LiasseFiscaleController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly CalculLiasse $calcul,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $liasse = $this->liasse();
        $lignes = $this->calcul->calculer($liasse);
        if ($f = $request->input('formulaire')) {
            $lignes = array_values(array_filter($lignes, fn ($l) => $l['formulaire'] === $f));
        }

        return response()->json(['data' => [
            'liasse' => $this->resume($liasse),
            'formulaires' => LiasseFiscaleParDefaut::FORMULAIRES,
            'lignes' => $lignes,
        ]]);
    }

    public function controle(): JsonResponse
    {
        $liasse = $this->liasse();
        $controles = $this->calcul->controles($liasse, $this->calcul->calculer($liasse));

        return response()->json(['data' => ['controles' => $controles, 'ok' => collect($controles)->every('ok')]]);
    }

    /** Saisit (ou efface, valeur nulle) la valeur d'une ligne. */
    public function saisir(Request $request, string $code): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $liasse = $this->liasse();
        $this->exigerBrouillon($liasse);
        $ligne = LigneLiasse::duDossier($liasse->entreprise_id)->where('code', $code)->firstOrFail();
        $valeur = $request->validate(['valeur' => ['nullable', 'numeric', 'between:-999999999999,999999999999']])['valeur'] ?? null;

        if ($valeur === null || $valeur === '') {
            SaisieLiasse::where('liasse_fiscale_id', $liasse->id)->where('code', $ligne->code)->delete();
        } else {
            SaisieLiasse::updateOrCreate(['liasse_fiscale_id' => $liasse->id, 'code' => $ligne->code], ['valeur' => Montant::texte(Montant::de((string) $valeur))]);
        }

        return $this->show($request->merge(['formulaire' => $ligne->formulaire]));
    }

    public function action(Request $request, string $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $liasse = $this->liasse();
        match ($action) {
            'valider' => $liasse->update(['statut' => 'validee', 'validee_le' => now()]),
            'rouvrir' => $liasse->update(['statut' => 'brouillon', 'validee_le' => null]),
            'effacer-saisies' => $this->effacerSaisies($liasse),
            default => abort(404),
        };

        return $this->show($request);
    }

    /** Paramétrage d'une ligne : mode de calcul, sens, plages de comptes, formule. */
    public function majLigne(Request $request, int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $ligne = LigneLiasse::duDossier($this->contexte->entreprise()->id)->findOrFail($id);
        $donnees = $request->validate([
            'calcul' => ['required', Rule::in(LigneLiasse::CALCULS)],
            'sens' => ['required', Rule::in(['debit', 'credit'])],
            'plages' => ['nullable', 'string', 'max:255'],
            'formule' => ['nullable', 'string', 'max:500'],
        ]);
        $formule = str_starts_with($donnees['calcul'], 'total');
        try {
            if ($formule) {
                $codes = LigneLiasse::duDossier($ligne->entreprise_id)->pluck('code')->map(fn ($c) => strtoupper($c));
                foreach (Plages::formule($donnees['formule'] ?? '') as [, $code]) {
                    if (! $codes->contains($code)) {
                        throw new InvalidArgumentException("Code « {$code} » inconnu dans la liasse.");
                    }
                }
            } else {
                Plages::analyser($donnees['plages'] ?? null);
            }
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([$formule ? 'formule' : 'plages' => $e->getMessage()]);
        }
        $ligne->update([
            'calcul' => $donnees['calcul'], 'sens' => $donnees['sens'],
            'plages' => $formule ? null : ($donnees['plages'] ?? null),
            'formule' => $formule ? $donnees['formule'] : null,
        ]);

        return response()->json(['data' => $ligne->refresh()]);
    }

    public function export(Request $request, Exporteur $exporteur): Response
    {
        $request->validate(['formulaire' => ['required', Rule::in(array_keys(LiasseFiscaleParDefaut::FORMULAIRES))], 'format' => ['required', Rule::in(['xlsx', 'pdf'])]]);
        $liasse = $this->liasse();
        $exercice = $this->contexte->exercice();
        $f = (string) $request->input('formulaire');
        $lignes = array_values(array_filter($this->calcul->calculer($liasse), fn ($l) => $l['formulaire'] === $f));

        $tableau = new Tableau(
            'Liasse fiscale — '.LiasseFiscaleParDefaut::FORMULAIRES[$f],
            $this->contexte->entreprise()->raison_sociale." — exercice {$exercice->code}",
            [
                ['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'libelle', 'libelle' => 'Libellé'], ['cle' => 'type', 'libelle' => 'Type'],
                ['cle' => 'n', 'libelle' => 'Exercice N', 'type' => 'montant'], ['cle' => 'n1', 'libelle' => 'Exercice N−1', 'type' => 'montant'],
            ],
            array_map(fn ($l) => [
                'code' => $l['code'], 'libelle' => ($l['niveau'] > 0 ? '   ' : '').$l['libelle'], 'type' => $l['type'], 'n' => $l['n'], 'n1' => $l['n1'],
            ] + ($l['niveau'] === 0 && $l['type'] !== 'SAISIE_MANUELLE' ? ['_style' => 'total'] : []), $lignes),
            null,
            true,
        );

        return $exporteur->telecharger($tableau, (string) $request->input('format'));
    }

    private function liasse(): LiasseFiscale
    {
        $entreprise = $this->contexte->entreprise();
        CalculLiasse::initialiser($entreprise);

        return LiasseFiscale::withoutGlobalScopes()->firstOrCreate(
            ['entreprise_id' => $entreprise->id, 'exercice_id' => $this->contexte->exercice()->id],
            ['cabinet_id' => $entreprise->cabinet_id],
        );
    }

    private function exigerBrouillon(LiasseFiscale $liasse): void
    {
        if ($liasse->statut !== 'brouillon') {
            throw ValidationException::withMessages(['liasse' => 'La liasse est validée : rouvrez-la pour la modifier.']);
        }
    }

    private function effacerSaisies(LiasseFiscale $liasse): void
    {
        $this->exigerBrouillon($liasse);
        $liasse->saisies()->delete();
    }

    /** @return array<string, mixed> */
    private function resume(LiasseFiscale $liasse): array
    {
        $exercice = $this->contexte->exercice()->loadMissing('precedent');

        return [
            'id' => $liasse->id, 'statut' => $liasse->statut, 'validee_le' => $liasse->validee_le,
            'exercice' => $exercice->code, 'exercice_precedent' => $exercice->precedent?->code,
        ];
    }
}
