<?php

namespace App\Domains\Accounting\Http\Resources;

use App\Domains\Accounting\Models\Ecriture;
use App\Support\Montant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Ecriture
 */
class EcritureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'exercice_id' => $this->exercice_id,
            'journal_id' => $this->journal_id,
            'journal' => $this->whenLoaded('journal', fn () => $this->journal->only('id', 'code', 'libelle', 'type')),
            'numero_piece' => $this->numero_piece,
            'mois_numerotation' => $this->mois_numerotation,
            'date' => $this->date->toDateString(),
            'date_operation' => $this->date_operation?->toDateString(),
            'libelle' => $this->libelle,
            'reference' => $this->reference,
            'statut' => $this->statut->value,
            'source' => $this->source->value,
            'contrepassation_de_id' => $this->contrepassation_de_id,
            'validated_at' => $this->validated_at?->toIso8601String(),
            // Présent uniquement si la liste a chargé withSum('lignes', 'debit')
            'total' => $this->when(
                array_key_exists('lignes_sum_debit', $this->resource->getAttributes()),
                fn () => Montant::texte(Montant::de((string) $this->resource->getAttributes()['lignes_sum_debit'])),
            ),
            'lignes' => $this->whenLoaded('lignes', fn () => $this->lignes->map(fn ($l) => [
                'id' => $l->id,
                'ordre' => $l->ordre,
                'compte_id' => $l->compte_id,
                'compte' => $l->relationLoaded('compte') ? $l->compte?->only('id', 'numero', 'libelle', 'collectif') : null,
                'tiers_id' => $l->tiers_id,
                'tiers' => $l->relationLoaded('tiers') ? $l->tiers?->only('id', 'code', 'nom') : null,
                'libelle' => $l->libelle,
                'debit' => $l->debit,
                'credit' => $l->credit,
                'echeance' => $l->echeance?->toDateString(),
                'operation_tresorerie_id' => $l->getAttribute('operation_tresorerie_id'),
                'operation_tresorerie' => $l->relationLoaded('operationTresorerie') ? $l->operationTresorerie?->only('id', 'code', 'libelle') : null,
                'lettre' => $l->lettrage_id !== null,
            ])),
        ];
    }
}
