<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Models\Exercice;
use Illuminate\Validation\ValidationException;

/**
 * Crée l'écriture inverse d'une écriture validée (débit ↔ crédit), au brouillard.
 */
final class ContrepasserEcriture
{
    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    public function executer(Ecriture $origine, Exercice $exercice, string $date, int $auteurId): Ecriture
    {
        if (! $origine->estValidee()) {
            throw ValidationException::withMessages(['ecriture' => 'Seule une écriture validée se contrepasse. Modifiez ou supprimez le brouillard.']);
        }
        if (Ecriture::where('contrepassation_de_id', $origine->id)->exists()) {
            throw ValidationException::withMessages(['ecriture' => 'Cette écriture a déjà été contrepassée.']);
        }

        $origine->loadMissing(['lignes', 'journal']);

        $inverse = $this->enregistrer->executer($exercice, [
            'journal_id' => $origine->journal_id,
            'date' => $date,
            'libelle' => "Contrepassation {$origine->journal->code} n° {$origine->numero_piece} — {$origine->libelle}",
            'reference' => $origine->reference,
            'lignes' => $origine->lignes->map(fn ($l) => [
                'compte_id' => $l->compte_id,
                'tiers_id' => $l->tiers_id,
                'libelle' => $l->libelle,
                'debit' => $l->credit,
                'credit' => $l->debit,
                'echeance' => $l->echeance?->toDateString(),
                'taux_taxe_id' => $l->getAttribute('taux_taxe_id'),
                'operation_tresorerie_id' => $l->getAttribute('operation_tresorerie_id'),
            ])->all(),
        ], null, SourceEcriture::Contrepassation, $auteurId);

        $inverse->update(['contrepassation_de_id' => $origine->id]);

        return $inverse;
    }
}
