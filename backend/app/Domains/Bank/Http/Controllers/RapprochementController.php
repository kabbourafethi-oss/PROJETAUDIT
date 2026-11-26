<?php

namespace App\Domains\Bank\Http\Controllers;

use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Bank\Services\ServiceRapprochement;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rapprochement bancaire d'un compte du dossier, et état de rapprochement.
 */
class RapprochementController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ServiceRapprochement $service,
    ) {}

    /** Les deux colonnes à rapprocher : relevé non rapproché / écritures de banque non rapprochées. */
    public function candidats(Request $request): JsonResponse
    {
        $compte = $this->compte($request);

        $releve = LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'a_traiter')
            ->orderBy('date')->orderBy('id')->limit(2000)->get(['id', 'date', 'libelle', 'reference', 'debit', 'credit', 'compte_id', 'ecriture_id']);

        $comptables = $this->service->lignesComptablesLibres($compte)->orderBy('e.date')->limit(2000)->get()
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'ecriture_id' => (int) $l->ecriture_id, 'date' => substr((string) $l->date, 0, 10), 'journal' => $l->journal,
                'numero_piece' => (int) $l->numero_piece, 'libelle' => $l->libelle, 'reference' => $l->reference, 'statut' => $l->statut,
                'debit' => Montant::texte(Montant::de((string) $l->debit)), 'credit' => Montant::texte(Montant::de((string) $l->credit)),
            ]);

        $rapprochees = LigneReleve::where('compte_bancaire_id', $compte->id)->where('statut', 'rapprochee')
            ->with('ligneEcriture.ecriture:id,numero_piece,date,journal_id')
            ->orderByDesc('date')->limit(200)->get();

        return response()->json(['data' => ['releve' => $releve, 'comptables' => $comptables, 'rapprochees' => $rapprochees]]);
    }

    public function rapprocher(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $request->validate(['ligne_releve_id' => ['required', 'integer'], 'ligne_ecriture_id' => ['required', 'integer']]);
        $this->service->rapprocher($this->compte($request), (int) $p['ligne_releve_id'], (int) $p['ligne_ecriture_id']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function delier(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $request->validate(['ligne_releve_id' => ['required', 'integer']]);
        $this->service->delier($this->compte($request), (int) $p['ligne_releve_id']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function automatique(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $jours = $request->validate(['jours' => ['nullable', 'integer', 'between:0,60']])['jours'] ?? 5;

        return response()->json(['data' => ['rapprochees' => $this->service->automatique($this->compte($request), (int) $jours)]]);
    }

    /** État de rapprochement à une date (?format=xlsx|pdf pour l'export). */
    public function etat(Request $request, Exporteur $exporteur): Response
    {
        $request->validate(['date' => ['nullable', 'date'], 'format' => ['nullable', 'in:json,xlsx,pdf']]);
        $compte = $this->compte($request)->load('compte:id,numero,libelle');
        $exercice = $this->contexte->exercice();
        $date = $request->input('date', $exercice->date_fin->toDateString());
        $etat = $this->service->etat($compte, $exercice, $date);

        if ($request->input('format', 'json') === 'json') {
            return response()->json(['data' => $etat]);
        }

        $lignes = [
            ['libelle' => 'Solde comptable du compte '.$compte->compte->numero, 'montant' => $etat['solde_comptable']],
            ['libelle' => '− Écritures non encore passées en banque', 'montant' => $etat['non_passees_en_banque']],
            ['libelle' => '+ Mouvements bancaires non comptabilisés', 'montant' => $etat['non_comptabilisees']],
            ['_style' => 'total', 'libelle' => 'Solde bancaire théorique', 'montant' => $etat['solde_theorique']],
            ['libelle' => 'Solde du relevé', 'montant' => $etat['solde_releve']],
            ['_style' => 'total', 'libelle' => 'Écart', 'montant' => $etat['ecart']],
            ['_style' => 'titre', 'libelle' => 'Suspens comptables (non passés en banque)'],
            ...collect($etat['suspens_comptables'])->map(fn ($l) => ['date' => $l['date'], 'libelle' => "{$l['journal']} {$l['numero_piece']} — {$l['libelle']}", 'montant' => Montant::texte(Montant::de($l['debit'])->minus(Montant::de($l['credit'])))])->all(),
            ['_style' => 'titre', 'libelle' => 'Suspens bancaires (non comptabilisés)'],
            ...collect($etat['suspens_bancaires'])->map(fn ($l) => ['date' => $l['date'], 'libelle' => $l['libelle'], 'montant' => Montant::texte(Montant::de($l['credit'])->minus(Montant::de($l['debit'])))])->all(),
        ];

        return $exporteur->telecharger(new Tableau(
            "État de rapprochement — {$compte->libelle}",
            $this->contexte->entreprise()->raison_sociale.' — au '.Carbon::parse($date)->format('d/m/Y'),
            [['cle' => 'date', 'libelle' => 'Date'], ['cle' => 'libelle', 'libelle' => 'Libellé'], ['cle' => 'montant', 'libelle' => 'Montant', 'type' => 'montant']],
            $lignes,
        ), (string) $request->input('format'));
    }

    private function compte(Request $request): CompteBancaire
    {
        $request->validate(['compte_bancaire_id' => ['required', 'integer']]);

        return CompteBancaire::where('entreprise_id', $this->contexte->entreprise()->id)->findOrFail($request->integer('compte_bancaire_id'));
    }
}
