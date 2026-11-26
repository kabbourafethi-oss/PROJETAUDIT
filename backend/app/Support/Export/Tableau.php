<?php

namespace App\Support\Export;

/**
 * Description neutre d'un état tabulaire, exportable en Excel ou en PDF.
 */
final class Tableau
{
    /**
     * @param  list<array{cle: string, libelle: string, type?: 'texte'|'montant'|'date'}>  $colonnes
     * @param  list<array<string, mixed>>  $lignes  une ligne peut porter '_style' => 'titre'|'total'
     * @param  array<string, mixed>|null  $totaux
     */
    public function __construct(
        public readonly string $titre,
        public readonly string $sousTitre,
        public readonly array $colonnes,
        public readonly array $lignes,
        public readonly ?array $totaux = null,
        public readonly bool $paysage = false,
    ) {}
}
