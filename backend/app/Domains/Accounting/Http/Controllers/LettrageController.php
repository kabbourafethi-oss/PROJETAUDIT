<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Services\Lettrage\ServiceLettrage;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Montant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Lettrage des comptes du dossier en cours (tous exercices confondus).
 */
class LettrageController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ServiceLettrage $service,
    ) {}

    /** Comptes lettrables avec leur reste à lettrer. */
    public function comptes(): JsonResponse
    {
        $entreprise = $this->contexte->entreprise()->id;

        $stats = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.entreprise_id', $entreprise)->whereNull('l.lettrage_id')
            ->groupBy('l.compte_id')
            ->selectRaw('l.compte_id, COUNT(*) AS n, SUM(l.debit) AS d, SUM(l.credit) AS c')
            ->get()->keyBy('compte_id');

        $comptes = Compte::duDossier($entreprise)->where('lettrable', true)->orderBy('numero')->get()
            ->map(function (Compte $c) use ($stats) {
                $s = $stats->get($c->id);

                return [
                    'id' => $c->id, 'numero' => $c->numero, 'libelle' => $c->libelle, 'collectif' => $c->collectif, 'type' => $c->type->value,
                    'lignes_non_lettrees' => (int) ($s->n ?? 0),
                    'solde_non_lettre' => Montant::texte(Montant::de((string) ($s->d ?? '0'))->minus(Montant::de((string) ($s->c ?? '0')))),
                ];
            });

        return response()->json(['data' => $comptes]);
    }

    /** Lignes d'un compte lettrable (filtre : tiers, état). */
    public function lignes(Request $request, int $compteId): JsonResponse
    {
        $request->validate(['tiers_id' => ['nullable', 'integer'], 'etat' => ['nullable', 'in:non_lettrees,lettrees,toutes']]);
        $compte = Compte::duDossier($this->contexte->entreprise()->id)->findOrFail($compteId);

        $lignes = $this->service->lignesDuDossier($compte->entreprise_id)
            ->leftJoin('lettrages as lt', 'lt.id', '=', 'l.lettrage_id')
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->addSelect(['lt.code as lettrage_code', 'lt.type as lettrage_type', 't.code as tiers_code', 't.nom as tiers_nom', 'j.code as journal'])
            ->where('l.compte_id', $compte->id)
            ->when($request->filled('tiers_id'), fn ($q) => $q->where('l.tiers_id', $request->integer('tiers_id')))
            ->when($request->input('etat', 'non_lettrees') === 'non_lettrees', fn ($q) => $q->whereNull('l.lettrage_id'))
            ->when($request->input('etat') === 'lettrees', fn ($q) => $q->whereNotNull('l.lettrage_id'))
            ->orderBy('t.code')->orderBy('e.date')->orderBy('l.id')
            ->limit(2000)->get()
            ->map(fn ($l) => [
                'id' => (int) $l->id, 'ecriture_id' => (int) $l->ecriture_id, 'date' => substr((string) $l->date, 0, 10),
                'journal' => $l->journal, 'numero_piece' => (int) $l->numero_piece, 'reference' => $l->reference, 'libelle' => $l->libelle,
                'tiers_id' => $l->tiers_id ? (int) $l->tiers_id : null, 'tiers_code' => $l->tiers_code, 'tiers_nom' => $l->tiers_nom,
                'debit' => Montant::texte(Montant::de((string) $l->debit)), 'credit' => Montant::texte(Montant::de((string) $l->credit)),
                'lettrage_id' => $l->lettrage_id ? (int) $l->lettrage_id : null, 'lettrage_code' => $l->lettrage_code, 'lettrage_type' => $l->lettrage_type,
                'statut' => $l->statut,
            ]);

        return response()->json(['data' => ['compte' => $compte->only('id', 'numero', 'libelle', 'collectif'), 'lignes' => $lignes]]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $donnees = $request->validate([
            'ligne_ids' => ['required', 'array', 'min:2', 'max:500'],
            'ligne_ids.*' => ['integer'],
            'partiel' => ['sometimes', 'boolean'],
        ]);

        $lettrage = $this->service->lettrer(
            $this->contexte->entreprise()->id,
            array_map('intval', $donnees['ligne_ids']),
            (bool) ($donnees['partiel'] ?? false),
            $this->utilisateur($request)->id,
        );

        return response()->json(['data' => $lettrage->only('id', 'code', 'type', 'ecart')], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $this->service->delettrer($this->contexte->entreprise()->id, $id);

        return response()->json(null, 204);
    }

    public function automatique(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $p = $request->validate([
            'compte_id' => ['nullable', 'integer'],
            'strategies' => ['required', 'array', 'min:1'],
            'strategies.*' => ['in:reference,montant,combinaison'],
            'max_lignes' => ['nullable', 'integer', 'between:2,6'],
            'jours' => ['nullable', 'integer', 'between:0,366'],
        ]);
        if (! empty($p['compte_id'])) {
            Compte::duDossier($this->contexte->entreprise()->id)->findOrFail($p['compte_id']);
        }

        $resultat = $this->service->automatique(
            $this->contexte->entreprise()->id,
            $p['compte_id'] ?? null,
            $p['strategies'],
            $p['max_lignes'] ?? 4,
            $p['jours'] ?? 90,
            $this->utilisateur($request)->id,
        );

        return response()->json(['data' => $resultat]);
    }

    private function utilisateur(Request $request): User
    {
        /** @var User $u */
        $u = $request->user();

        return $u;
    }
}
