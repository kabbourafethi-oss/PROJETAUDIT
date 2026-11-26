<?php

namespace App\Domains\Documents\Data;

/**
 * Classeur par défaut du cabinet, repris de Kompta : 6 familles de documents et 18 types.
 * Le journal proposé au traitement d'un document est celui de sa famille (modifiable par type).
 */
final class DocumentsParDefaut
{
    /** @return list<array{code: string, libelle: string, ordre: int, journal_code: ?string}> */
    public static function familles(): array
    {
        return [
            ['code' => 'ACHAT', 'libelle' => 'Achat', 'ordre' => 1, 'journal_code' => 'ACH'],
            ['code' => 'VENTE', 'libelle' => 'Vente', 'ordre' => 2, 'journal_code' => 'VTE'],
            ['code' => 'BANQUE', 'libelle' => 'Banque', 'ordre' => 3, 'journal_code' => 'BQ1'],
            ['code' => 'CAISSE', 'libelle' => 'Caisse', 'ordre' => 4, 'journal_code' => 'CAI'],
            ['code' => 'OD', 'libelle' => 'Opération diverse', 'ordre' => 5, 'journal_code' => 'OD'],
            ['code' => 'AUTRES', 'libelle' => 'Autres', 'ordre' => 6, 'journal_code' => null],
        ];
    }

    /**
     * Types : code, libellé, famille, sens de la proposition d'écriture (achat, vente, avoir…).
     *
     * @return list<array{code: string, libelle: string, famille: string, nature: ?string}>
     */
    public static function types(): array
    {
        $t = fn (string $code, string $libelle, string $famille, ?string $nature = null) => compact('code', 'libelle', 'famille', 'nature');

        return [
            $t('FACTURE_ACHAT', 'Facture achat', 'ACHAT', 'achat'),
            $t('AVOIR_ACHAT', 'Avoir achat', 'ACHAT', 'avoir_achat'),
            $t('DOSSIER_IMPORT', 'Dossier import', 'ACHAT'),
            $t('FACTURE_VENTE', 'Facture vente', 'VENTE', 'vente'),
            $t('AVOIR_VENTE', 'Avoir vente', 'VENTE', 'avoir_vente'),
            $t('DOSSIER_EXPORT', 'Dossier export', 'VENTE'),
            $t('CHEQUE', 'Chèque', 'BANQUE'),
            $t('ORDRE_VIREMENT', 'Ordre de virement', 'BANQUE'),
            $t('PIECE_BQ', 'Pièce banque', 'BANQUE'),
            $t('RELEVE_BQ', 'Relevé bancaire', 'BANQUE'),
            $t('EXTRAIT_BQ', 'Extrait banque', 'BANQUE'),
            $t('TRAITE', 'Traite', 'BANQUE'),
            $t('CAISSE', 'Pièce caisse', 'CAISSE'),
            $t('RS_VENTE', 'RS sur vente', 'OD'),
            $t('RS_ACHAT', 'RS sur achat', 'OD'),
            $t('BON_COMMANDE', 'Bon de commande', 'AUTRES'),
            $t('CONTRAT', 'Contrat', 'AUTRES'),
            $t('AUTRES', 'Autres', 'AUTRES'),
        ];
    }
}
