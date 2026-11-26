<?php

namespace App\Domains\Accounting\Services\Etats;

use App\Domains\Core\Models\Exercice;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Filtres communs aux états comptables : exercice, période, plage de comptes, journal, brouillard.
 */
final class FiltresEtat
{
    public function __construct(
        public readonly Exercice $exercice,
        public readonly Carbon $du,
        public readonly Carbon $au,
        public readonly ?string $compteDe = null,
        public readonly ?string $compteA = null,
        public readonly ?int $journalId = null,
        public readonly bool $inclureBrouillard = true,
    ) {}

    public static function depuisRequete(Request $request, Exercice $exercice): self
    {
        $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date', 'after_or_equal:du'],
            'compte_de' => ['nullable', 'string', 'max:10'],
            'compte_a' => ['nullable', 'string', 'max:10'],
            'journal_id' => ['nullable', 'integer'],
            'inclure_brouillard' => ['nullable', 'boolean'],
        ]);

        return new self(
            $exercice,
            $request->filled('du') ? Carbon::parse($request->string('du')->toString()) : $exercice->date_debut->copy(),
            $request->filled('au') ? Carbon::parse($request->string('au')->toString()) : $exercice->date_fin->copy(),
            $request->filled('compte_de') ? $request->string('compte_de')->toString() : null,
            $request->filled('compte_a') ? $request->string('compte_a')->toString() : null,
            $request->filled('journal_id') ? $request->integer('journal_id') : null,
            $request->boolean('inclure_brouillard', true),
        );
    }

    /**
     * Requête de base : lignes de l'exercice jointes à leur écriture et leur compte.
     * Filtre sur le dossier, l'exercice, le statut et la plage de comptes (pas sur les dates).
     */
    public function requeteLignes(): Builder
    {
        $q = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.entreprise_id', $this->exercice->entreprise_id)
            ->where('e.exercice_id', $this->exercice->id);

        if (! $this->inclureBrouillard) {
            $q->where('e.statut', 'validee');
        }
        if ($this->journalId) {
            $q->where('e.journal_id', $this->journalId);
        }
        if ($this->compteDe) {
            $q->where('c.numero', '>=', $this->compteDe);
        }
        if ($this->compteA) {
            // « 4119 » inclut 4119xxx : on borne par le préfixe suivi de caractères hauts
            $q->where('c.numero', '<=', $this->compteA.'~');
        }

        return $q;
    }

    public function duTexte(): string
    {
        return $this->du->toDateString();
    }

    public function auTexte(): string
    {
        return $this->au->toDateString();
    }
}
