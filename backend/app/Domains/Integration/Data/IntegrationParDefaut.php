<?php

namespace App\Domains\Integration\Data;

/**
 * Paramétrage par défaut de l'intégration externe, repris de Kompta (« Génération écriture »).
 *
 *  - TYPES_MONTANT : les 17 types de montant d'une ligne de modèle (+ « montant réglé » des paiements) ;
 *  - types() : les types de modèle (Achat marchandises, Achat honoraires…) avec leur nature, leur
 *    compte de charge / produit / trésorerie et leur journal ;
 *  - lignes() : lignes du modèle standard d'une nature (compte null = compte du tiers).
 *
 * ⚠ À VÉRIFIER (docs/SEEDS_A_VERIFIER.md, § 11b) : comptes proposés, sur le plan SCE par défaut.
 */
final class IntegrationParDefaut
{
    public const TYPES_MONTANT = [
        'ht_19' => 'Montant hors TVA 19%',
        'ht_13' => 'Montant hors TVA 13%',
        'ht_7' => 'Montant hors TVA 7%',
        'ht_0' => 'Montant hors TVA 0%',
        'tva_19' => 'TVA 19%',
        'tva_13' => 'TVA 13%',
        'tva_7' => 'TVA 7%',
        'escompte' => 'Escompte',
        'taxe_forfaitaire' => 'Taxe régime forfaitaire',
        'retenue' => 'Retenue',
        'fodec' => 'Taxe FODEC',
        'timbre' => 'Timbre',
        'taxe_consommation' => 'Taxe consommation',
        'taxe_sejour' => 'Taxe séjour',
        'equilibrage_positif' => 'Équilibrage positif',
        'equilibrage_negatif' => 'Équilibrage négatif',
        'ttc' => 'Montant TTC',
        'reglement' => 'Montant réglé (trésorerie)',
    ];

    public const SENS = ['debit' => 'Débiteur', 'credit' => 'Créditeur', 'debit_credit' => 'Débiteur/Créditeur'];

    public const CATEGORIES = [
        'facture_client' => 'Factures clients',
        'facture_fournisseur' => 'Factures fournisseurs',
        'paiement_client' => 'Paiements clients',
        'paiement_fournisseur' => 'Paiements fournisseurs',
    ];

    /** Nature retenue par défaut pour une catégorie de pièce (quand la pièce ne précise pas son type). */
    public const NATURE_PAR_CATEGORIE = [
        'facture_client' => 'vente',
        'facture_fournisseur' => 'achat',
        'paiement_client' => 'encaissement',
        'paiement_fournisseur' => 'decaissement',
    ];

    /** Écart d'arrondi maximal absorbé par les lignes d'équilibrage (en dinars). */
    public const TOLERANCE_EQUILIBRAGE = '0.010';

    /**
     * Types de modèle : code, libellé, famille, nature, compte proposé, journal.
     *
     * @return list<array{code: string, libelle: string, famille: string, nature: string, compte_defaut: ?string, journal_defaut: ?string}>
     */
    public static function types(): array
    {
        $t = fn (string $code, string $libelle, string $famille, string $nature, ?string $compte, ?string $journal) => [
            'code' => $code, 'libelle' => $libelle, 'famille' => $famille, 'nature' => $nature, 'compte_defaut' => $compte, 'journal_defaut' => $journal,
        ];
        $achat = fn (string $code, string $libelle, string $compte) => $t($code, $libelle, 'ACHAT', 'achat', $compte, 'ACH');
        $vente = fn (string $code, string $libelle, string $compte) => $t($code, $libelle, 'VENTE', 'vente', $compte, 'VTE');

        return [
            $achat('ACHAT_ENTRETIEN', 'Achat Entretien et Réparation', '615'),
            $achat('ACHAT_EQUIPEMENT', 'Achat Equip. Bureau et Mat. Informatique', '228'),
            $achat('ACHAT_TELECOM', 'Achat Frais Internet et Télécommunication', '626'),
            $achat('ACHAT_HONORAIRES', 'Achat Honoraires', '622'),
            $achat('ACHAT_INSTALLATION', 'Achat Installation Générale', '228'),
            $achat('ACHAT_LOCATION', 'Achat Location', '613'),
            $achat('ACHAT_LOGICIEL', 'Achat Logiciel', '213'),
            $achat('ACHAT_MARCHANDISE', 'Achat Marchandises', '607'),
            $achat('ACHAT_CONSOMMABLES', 'Achat de matières consommables', '602'),
            $achat('ACHAT_MATIERES', 'Achat Matières premières et fournitures liées', '601'),
            $achat('ACHAT_NON_STOCKE', 'Achat Non Stocké', '606'),
            $achat('ACHAT_OOREDOO', 'Achat OOREDOO', '626'),
            $achat('ACHAT_ORANGE', 'Achat ORANGE', '626'),
            $achat('ACHAT_ASSURANCE', 'Achat Prime Assurance', '616'),
            $achat('ACHAT_SERVICES', 'Achat Services', '611'),
            $achat('ACHAT_STEG', 'Achat STEG', '606'),
            $achat('ACHAT_TT', 'Achat TT', '626'),
            $t('AVOIR_ACHAT', 'Avoir Achat', 'ACHAT', 'avoir_achat', '607', 'ACH'),
            $t('AVOIR_VENTE', 'Avoir Vente', 'VENTE', 'avoir_vente', '707', 'VTE'),
            $vente('PRESTATION_SERVICES', 'Prestation Services', '706'),
            $vente('TRAVAUX', 'Travaux', '704'),
            $vente('VENTE_MARCHANDISES', 'Vente Marchandises', '707'),
            $vente('VENTE_PRODUITS_FINIS', 'Ventes Produits Finis', '701'),
            $t('DECAISSEMENT_BANQUE', 'Décaissement Banque', 'AUTRES', 'decaissement', '532', 'BQ1'),
            $t('DECAISSEMENT_CAISSE', 'Décaissement Caisse', 'AUTRES', 'decaissement', '541', 'CAI'),
            $t('CHEQUE_FOURNISSEUR', 'Chèque/Traite Fournisseur', 'AUTRES', 'decaissement', '532', 'BQ1'),
            $t('ENCAISSEMENT_BANQUE', 'Encaissement Banque', 'AUTRES', 'encaissement', '532', 'BQ1'),
            $t('ENCAISSEMENT_CAISSE', 'Encaissement Caisse', 'AUTRES', 'encaissement', '541', 'CAI'),
            $t('CHEQUE_CLIENT', 'Chèque/Traite Client', 'AUTRES', 'encaissement', '532', 'BQ1'),
            $t('RS_ACHAT', 'RS sur achat', 'RS_ACHAT', 'rs_achat', '432', 'OD'),
            $t('RS_VENTE', 'RS sur vente', 'RS_VENTE', 'rs_vente', null, 'OD'),
        ];
    }

    /**
     * Lignes du modèle standard d'une nature : [type de montant, compte (null = tiers, « * » = compte du type), sens].
     * Les avoirs reprennent les lignes de la facture, sens inversés à la génération.
     *
     * @return list<array{0: string, 1: ?string, 2: string}>
     */
    public static function lignes(string $nature): array
    {
        return match ($nature) {
            'achat', 'avoir_achat' => [
                ['ht_19', '*', 'debit'], ['ht_13', '*', 'debit'], ['ht_7', '*', 'debit'], ['ht_0', '*', 'debit'],
                ['tva_19', '43662', 'debit'], ['tva_13', '43662', 'debit'], ['tva_7', '43662', 'debit'],
                ['escompte', null, 'credit'], ['taxe_forfaitaire', '*', 'debit'], ['retenue', '432', 'credit'],
                ['fodec', '*', 'debit'], ['timbre', '662', 'debit'], ['taxe_consommation', '*', 'debit'], ['taxe_sejour', '*', 'debit'],
                ['equilibrage_positif', '731', 'credit'], ['equilibrage_negatif', '634', 'debit'], ['ttc', null, 'credit'],
            ],
            'vente', 'avoir_vente' => [
                ['ht_19', '*', 'credit'], ['ht_13', '*', 'credit'], ['ht_7', '*', 'credit'], ['ht_0', '*', 'credit'],
                ['tva_19', '43667', 'credit'], ['tva_13', '43667', 'credit'], ['tva_7', '43667', 'credit'],
                ['escompte', null, 'debit'], ['retenue', null, 'debit'], ['fodec', '4367', 'credit'], ['timbre', '437', 'credit'],
                ['taxe_consommation', '4367', 'credit'], ['taxe_sejour', '437', 'credit'],
                ['equilibrage_positif', '731', 'credit'], ['equilibrage_negatif', '634', 'debit'], ['ttc', null, 'debit'],
            ],
            'encaissement' => [['reglement', '*', 'debit'], ['ttc', null, 'credit']],
            'decaissement' => [['ttc', null, 'debit'], ['reglement', '*', 'credit']],
            'rs_achat' => [['ttc', null, 'debit'], ['retenue', '*', 'credit']],
            'rs_vente' => [['retenue', '*', 'debit'], ['ttc', null, 'credit']],
            default => [],
        };
    }
}
