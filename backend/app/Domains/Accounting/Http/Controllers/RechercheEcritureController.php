<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Recherche multicritère des lignes d'écriture du dossier (tous exercices ou exercice en cours).
 */
class RechercheEcritureController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'montant' => ['nullable', 'string', 'max:20'],
            'montant_min' => ['nullable', 'string', 'max:20'],
            'montant_max' => ['nullable', 'string', 'max:20'],
            'libelle' => ['nullable', 'string', 'max:100'],
            'compte_id' => ['nullable', 'integer'],
            'tiers_id' => ['nullable', 'integer'],
            'journal_id' => ['nullable', 'integer'],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
            'piece' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:50'],
            'statut' => ['nullable', 'in:brouillard,validee'],
            'tous_exercices' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $q = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->join('exercices as x', 'x.id', '=', 'e.exercice_id')
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->where('e.entreprise_id', $this->contexte->entreprise()->id)
            ->when(! $request->boolean('tous_exercices'), fn (Builder $q) => $q->where('e.exercice_id', $this->contexte->exercice()->id));

        // Montant exact : au débit ou au crédit
        if ($request->filled('montant')) {
            $m = Montant::texte(Montant::de($request->string('montant')->toString()));
            $q->where(fn (Builder $w) => $w->where('l.debit', $m)->orWhere('l.credit', $m));
        }
        if ($request->filled('montant_min')) {
            $m = Montant::texte(Montant::de($request->string('montant_min')->toString()));
            $q->where(fn (Builder $w) => $w->where('l.debit', '>=', $m)->orWhere('l.credit', '>=', $m));
        }
        if ($request->filled('montant_max')) {
            $m = Montant::texte(Montant::de($request->string('montant_max')->toString()));
            $q->whereRaw('(CASE WHEN l.debit > 0 THEN l.debit ELSE l.credit END) <= ?', [$m]);
        }

        $q->when($request->filled('libelle'), fn (Builder $q) => $q->where(fn (Builder $w) => $w
            ->where('l.libelle', 'like', '%'.$request->string('libelle').'%')
            ->orWhere('e.libelle', 'like', '%'.$request->string('libelle').'%')))
            ->when($request->filled('compte_id'), fn (Builder $q) => $q->where('l.compte_id', $request->integer('compte_id')))
            ->when($request->filled('tiers_id'), fn (Builder $q) => $q->where('l.tiers_id', $request->integer('tiers_id')))
            ->when($request->filled('journal_id'), fn (Builder $q) => $q->where('e.journal_id', $request->integer('journal_id')))
            ->when($request->filled('du'), fn (Builder $q) => $q->whereDate('e.date', '>=', $request->string('du')->toString()))
            ->when($request->filled('au'), fn (Builder $q) => $q->whereDate('e.date', '<=', $request->string('au')->toString()))
            ->when($request->filled('piece'), fn (Builder $q) => $q->where('e.numero_piece', $request->integer('piece')))
            ->when($request->filled('reference'), fn (Builder $q) => $q->where('e.reference', 'like', '%'.$request->string('reference').'%'))
            ->when($request->filled('statut'), fn (Builder $q) => $q->where('e.statut', $request->string('statut')->toString()));

        $page = $q->select([
            'l.id', 'l.ecriture_id', 'l.libelle', 'l.debit', 'l.credit',
            'e.date', 'e.numero_piece', 'e.reference', 'e.statut', 'e.libelle as ecriture_libelle',
            'j.code as journal', 'c.numero as compte', 'c.libelle as compte_libelle', 't.code as tiers', 'x.code as exercice',
        ])
            ->orderByDesc('e.date')->orderByDesc('e.numero_piece')->orderBy('l.ordre')
            ->paginate($request->integer('per_page', 50));

        return response()->json([
            'data' => collect($page->items())->map(fn ($r) => [
                'id' => $r->id,
                'ecriture_id' => $r->ecriture_id,
                'date' => substr((string) $r->date, 0, 10),
                'exercice' => $r->exercice,
                'journal' => $r->journal,
                'numero_piece' => $r->numero_piece,
                'reference' => $r->reference,
                'libelle' => $r->libelle ?: $r->ecriture_libelle,
                'compte' => $r->compte,
                'compte_libelle' => $r->compte_libelle,
                'tiers' => $r->tiers,
                'debit' => Montant::texte(Montant::de((string) $r->debit)),
                'credit' => Montant::texte(Montant::de((string) $r->credit)),
                'statut' => $r->statut,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
