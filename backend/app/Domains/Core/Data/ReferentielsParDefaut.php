<?php

namespace App\Domains\Core\Data;

/**
 * Données initiales d'un nouveau cabinet.
 *
 * ⚠ À FAIRE VÉRIFIER PAR UN EXPERT-COMPTABLE (voir docs/SEEDS_A_VERIFIER.md) :
 *   le plan comptable ci-dessous est un plan SCE (loi 96-112) simplifié, et les taux
 *   de taxes sont des valeurs de départ. Le cabinet peut tout modifier depuis l'interface.
 */
final class ReferentielsParDefaut
{
    /**
     * Plan comptable SCE : [numéro, libellé, type, lettrable, collectif, sens].
     *
     * @return list<array{0: string, 1: string, 2: string, 3: bool, 4: bool, 5: ?string}>
     */
    public static function planComptable(): array
    {
        $g = fn (string $n, string $l, ?string $sens = null) => [$n, $l, 'general', false, false, $sens];

        return [
            // Classe 1 — Capitaux propres et passifs non courants
            $g('101', 'Capital social', 'credit'),
            $g('111', 'Réserve légale', 'credit'),
            $g('112', 'Réserves statutaires', 'credit'),
            $g('118', 'Autres réserves', 'credit'),
            $g('121', 'Résultats reportés', 'credit'),
            $g('128', "Résultat de l'exercice", null),
            $g('141', "Subventions d'investissement", 'credit'),
            $g('151', 'Provisions pour risques', 'credit'),
            $g('161', 'Emprunts obligataires', 'credit'),
            $g('162', 'Emprunts auprès des établissements financiers', 'credit'),
            $g('165', 'Dépôts et cautionnements reçus', 'credit'),

            // Classe 2 — Actifs non courants
            $g('211', 'Investissements de recherche et développement', 'debit'),
            $g('212', 'Concessions, brevets, licences, marques', 'debit'),
            $g('213', 'Logiciels', 'debit'),
            $g('214', 'Fonds commercial', 'debit'),
            $g('221', 'Terrains', 'debit'),
            $g('222', 'Constructions', 'debit'),
            $g('223', 'Installations techniques, matériel et outillage industriels', 'debit'),
            $g('224', 'Matériel de transport', 'debit'),
            $g('228', 'Autres immobilisations corporelles (mobilier, matériel de bureau, informatique)', 'debit'),
            $g('232', 'Immobilisations corporelles en cours', 'debit'),
            $g('251', 'Titres de participation', 'debit'),
            $g('275', 'Dépôts et cautionnements versés', 'debit'),
            $g('2812', 'Amortissements des concessions, brevets, licences', 'credit'),
            $g('2813', 'Amortissements des logiciels', 'credit'),
            $g('2822', 'Amortissements des constructions', 'credit'),
            $g('2823', 'Amortissements des installations techniques et matériel', 'credit'),
            $g('2824', 'Amortissements du matériel de transport', 'credit'),
            $g('2828', 'Amortissements des autres immobilisations corporelles', 'credit'),
            $g('291', 'Provisions pour dépréciation des immobilisations', 'credit'),

            // Classe 3 — Stocks
            $g('31', 'Stocks de matières premières et fournitures liées', 'debit'),
            $g('32', 'Stocks des autres approvisionnements', 'debit'),
            $g('33', 'Stocks des en-cours de production de biens', 'debit'),
            $g('35', 'Stocks de produits', 'debit'),
            $g('37', 'Stocks de marchandises', 'debit'),
            $g('39', 'Provisions pour dépréciation des stocks', 'credit'),

            // Classe 4 — Comptes de tiers
            ['401', "Fournisseurs d'exploitation", 'fournisseur', true, true, 'credit'],
            ['403', "Fournisseurs d'exploitation – effets à payer", 'fournisseur', true, false, 'credit'],
            ['404', "Fournisseurs d'immobilisations", 'fournisseur', true, true, 'credit'],
            ['408', 'Fournisseurs – factures non parvenues', 'fournisseur', true, false, 'credit'],
            ['409', 'Fournisseurs débiteurs (avances et acomptes)', 'fournisseur', true, false, 'debit'],
            ['411', 'Clients', 'client', true, true, 'debit'],
            ['413', 'Clients – effets à recevoir', 'client', true, false, 'debit'],
            ['416', 'Clients douteux ou litigieux', 'client', true, false, 'debit'],
            ['418', 'Clients – produits non encore facturés', 'client', true, false, 'debit'],
            ['419', 'Clients créditeurs (avances et acomptes)', 'client', true, false, 'credit'],
            ['421', 'Personnel – avances et acomptes', 'personnel', true, false, 'debit'],
            ['425', 'Personnel – rémunérations dues', 'personnel', true, false, 'credit'],
            $g('431', 'État – subventions à recevoir', 'debit'),
            $g('432', 'État – impôts et taxes retenus à la source', 'credit'),
            $g('434', 'État – impôts sur les bénéfices', 'credit'),
            ['43661', 'TVA déductible sur immobilisations', 'tva', false, false, 'debit'],
            ['43662', 'TVA déductible sur autres biens et services', 'tva', false, false, 'debit'],
            ['43667', 'TVA collectée', 'tva', false, false, 'credit'],
            ['43668', 'Crédit de TVA à reporter', 'tva', false, false, 'debit'],
            $g('4367', 'Autres taxes sur le chiffre d’affaires (FODEC, droit de consommation)', 'credit'),
            $g('437', 'Autres impôts, taxes et versements assimilés (TFP, FOPROLOS, TCL)', 'credit'),
            $g('453', 'Organismes sociaux (CNSS)', 'credit'),
            ['455', 'Associés – comptes courants', 'general', true, false, 'credit'],
            ['467', 'Autres comptes débiteurs ou créditeurs', 'general', true, false, null],
            $g('471', "Comptes d'attente", null),
            $g('486', "Charges constatées d'avance", 'debit'),
            $g('487', "Produits constatés d'avance", 'credit'),
            $g('491', 'Provisions pour dépréciation des comptes clients', 'credit'),

            // Classe 5 — Comptes financiers
            $g('505', 'Emprunts et dettes financières à moins d’un an', 'credit'),
            ['532', 'Banques', 'banque', false, false, 'debit'],
            ['541', 'Caisse', 'caisse', false, false, 'debit'],
            $g('581', 'Virements internes', null),

            // Classe 6 — Charges
            $g('601', 'Achats stockés – matières premières', 'debit'),
            $g('602', 'Achats stockés – autres approvisionnements', 'debit'),
            $g('604', "Achats d'études et prestations de services", 'debit'),
            $g('606', 'Achats non stockés de matières et fournitures', 'debit'),
            $g('607', 'Achats de marchandises', 'debit'),
            $g('609', 'Rabais, remises et ristournes obtenus sur achats', 'credit'),
            $g('611', 'Sous-traitance générale', 'debit'),
            $g('613', 'Locations', 'debit'),
            $g('615', 'Entretien et réparations', 'debit'),
            $g('616', "Primes d'assurances", 'debit'),
            $g('622', 'Rémunérations d’intermédiaires et honoraires', 'debit'),
            $g('623', 'Publicité, publications, relations publiques', 'debit'),
            $g('624', 'Transports de biens et transports collectifs du personnel', 'debit'),
            $g('625', 'Déplacements, missions et réceptions', 'debit'),
            $g('626', 'Frais postaux et de télécommunications', 'debit'),
            $g('627', 'Services bancaires et assimilés', 'debit'),
            $g('634', 'Charges diverses ordinaires', 'debit'),
            $g('640', 'Salaires et compléments de salaires', 'debit'),
            $g('647', 'Charges sociales légales', 'debit'),
            $g('651', "Charges d'intérêts", 'debit'),
            $g('661', 'Impôts, taxes et versements assimilés sur rémunérations', 'debit'),
            $g('662', 'Autres impôts, taxes et versements assimilés', 'debit'),
            $g('671', 'Pertes extraordinaires', 'debit'),
            $g('681', 'Dotations aux amortissements et aux provisions', 'debit'),
            $g('691', 'Impôts sur les bénéfices', 'debit'),

            // Classe 7 — Produits
            $g('701', 'Ventes de produits finis', 'credit'),
            $g('706', 'Prestations de services', 'credit'),
            $g('707', 'Ventes de marchandises', 'credit'),
            $g('709', 'Rabais, remises et ristournes accordés', 'debit'),
            $g('731', 'Produits divers ordinaires', 'credit'),
            $g('740', "Subventions d'exploitation", 'credit'),
            $g('751', 'Produits financiers', 'credit'),
            $g('771', 'Gains extraordinaires', 'credit'),
            $g('781', 'Reprises sur amortissements et provisions', 'credit'),
        ];
    }

    /** @return list<array{code: string, libelle: string}> */
    public static function famillesJournaux(): array
    {
        return [
            ['code' => 'ACH', 'libelle' => 'Achats'],
            ['code' => 'VTE', 'libelle' => 'Ventes'],
            ['code' => 'TRE', 'libelle' => 'Trésorerie'],
            ['code' => 'OD', 'libelle' => 'Opérations diverses'],
        ];
    }

    /** @return list<array{code: string, libelle: string, type: string, famille_code: string, contrepartie_numero: ?string}> */
    public static function journaux(): array
    {
        return [
            ['code' => 'ACH', 'libelle' => 'Journal des achats', 'type' => 'achat', 'famille_code' => 'ACH', 'contrepartie_numero' => null],
            ['code' => 'VTE', 'libelle' => 'Journal des ventes', 'type' => 'vente', 'famille_code' => 'VTE', 'contrepartie_numero' => null],
            ['code' => 'BQ1', 'libelle' => 'Banque principale', 'type' => 'banque', 'famille_code' => 'TRE', 'contrepartie_numero' => '532'],
            ['code' => 'CAI', 'libelle' => 'Caisse', 'type' => 'caisse', 'famille_code' => 'TRE', 'contrepartie_numero' => '541'],
            ['code' => 'OD', 'libelle' => 'Opérations diverses', 'type' => 'od', 'famille_code' => 'OD', 'contrepartie_numero' => null],
            ['code' => 'AN', 'libelle' => 'À-nouveaux', 'type' => 'a_nouveaux', 'famille_code' => 'OD', 'contrepartie_numero' => null],
            ['code' => 'PAI', 'libelle' => 'Paie', 'type' => 'paie', 'famille_code' => 'OD', 'contrepartie_numero' => null],
        ];
    }

    /** @return list<array{code: string, libelle: string}> */
    public static function formesJuridiques(): array
    {
        return [
            ['code' => 'SARL', 'libelle' => 'Société à responsabilité limitée'],
            ['code' => 'SUARL', 'libelle' => 'Société unipersonnelle à responsabilité limitée'],
            ['code' => 'SA', 'libelle' => 'Société anonyme'],
            ['code' => 'SNC', 'libelle' => 'Société en nom collectif'],
            ['code' => 'SCS', 'libelle' => 'Société en commandite simple'],
            ['code' => 'PP', 'libelle' => 'Personne physique (entreprise individuelle)'],
        ];
    }

    /** @return list<array{code: string, libelle: string}> */
    public static function activites(): array
    {
        return [
            ['code' => 'COM', 'libelle' => 'Commerce'],
            ['code' => 'IND', 'libelle' => 'Industrie'],
            ['code' => 'SER', 'libelle' => 'Services'],
            ['code' => 'BTP', 'libelle' => 'Bâtiment et travaux publics'],
            ['code' => 'PLI', 'libelle' => 'Profession libérale'],
            ['code' => 'AGR', 'libelle' => 'Agriculture et pêche'],
        ];
    }

    /** @return list<array{code: string, libelle: string, symbole: string, decimales: int, taux: ?string}> */
    public static function devises(): array
    {
        return [
            ['code' => 'TND', 'libelle' => 'Dinar tunisien', 'symbole' => 'DT', 'decimales' => 3, 'taux' => '1.000000'],
            ['code' => 'EUR', 'libelle' => 'Euro', 'symbole' => '€', 'decimales' => 2, 'taux' => null],
            ['code' => 'USD', 'libelle' => 'Dollar américain', 'symbole' => '$', 'decimales' => 2, 'taux' => null],
        ];
    }

    /**
     * Familles d'immobilisation par défaut. ⚠ Durées À VÉRIFIER (taux d'amortissement admis fiscalement).
     *
     * @return list<array{code: string, libelle: string, compte_immobilisation: string, compte_amortissement: string, compte_dotation: string, duree_annees: int, methode: string}>
     */
    public static function famillesImmobilisation(): array
    {
        $f = fn (string $code, string $libelle, string $immo, string $amort, int $duree) => [
            'code' => $code, 'libelle' => $libelle, 'compte_immobilisation' => $immo, 'compte_amortissement' => $amort,
            'compte_dotation' => '681', 'duree_annees' => $duree, 'methode' => 'lineaire',
        ];

        return [
            $f('LOGICIEL', 'Logiciels', '213', '2813', 3),
            $f('CONSTR', 'Constructions', '222', '2822', 20),
            $f('MAT_IND', 'Matériel et outillage industriels', '223', '2823', 10),
            $f('TRANSPORT', 'Matériel de transport', '224', '2824', 5),
            $f('INFO', 'Matériel informatique', '228', '2828', 3),
            $f('MOBILIER', 'Mobilier et matériel de bureau', '228', '2828', 10),
        ];
    }

    /**
     * Formats de relevés génériques (à compléter avec les formats réels de chaque banque).
     *
     * @return list<array{code: string, libelle: string, banque: ?string, separateur: ?string, ligne_entete: int, format_date: string, montant_signe: bool, mapping: array<string, string>}>
     */
    public static function formatsReleves(): array
    {
        return [
            [
                'code' => 'STD', 'libelle' => 'Standard (débit / crédit séparés)', 'banque' => null, 'separateur' => null,
                'ligne_entete' => 1, 'format_date' => 'd/m/Y', 'montant_signe' => false,
                'mapping' => ['date' => 'Date', 'libelle' => 'Libellé', 'reference' => 'Référence', 'debit' => 'Débit', 'credit' => 'Crédit', 'solde' => 'Solde'],
            ],
            [
                'code' => 'SIGNE', 'libelle' => 'Montant signé (+ entrée / − sortie)', 'banque' => null, 'separateur' => null,
                'ligne_entete' => 1, 'format_date' => 'd/m/Y', 'montant_signe' => true,
                'mapping' => ['date' => 'Date', 'libelle' => 'Libellé', 'montant' => 'Montant', 'solde' => 'Solde'],
            ],
        ];
    }

    /**
     * ⚠ Valeurs de départ À VÉRIFIER (taux en vigueur, dates d'effet, comptes).
     *
     * @return list<array{code: string, libelle: string, type: string, taux: ?string, montant_fixe: ?string, compte_numero: ?string, effet_debut: string}>
     */
    public static function tauxTaxes(): array
    {
        return [
            ['code' => 'TVA19', 'libelle' => 'TVA 19 %', 'type' => 'tva', 'taux' => '19', 'montant_fixe' => null, 'compte_numero' => '43667', 'effet_debut' => '2018-01-01'],
            ['code' => 'TVA13', 'libelle' => 'TVA 13 %', 'type' => 'tva', 'taux' => '13', 'montant_fixe' => null, 'compte_numero' => '43667', 'effet_debut' => '2018-01-01'],
            ['code' => 'TVA7', 'libelle' => 'TVA 7 %', 'type' => 'tva', 'taux' => '7', 'montant_fixe' => null, 'compte_numero' => '43667', 'effet_debut' => '2018-01-01'],
            ['code' => 'TVA0', 'libelle' => 'Exonéré de TVA', 'type' => 'tva', 'taux' => '0', 'montant_fixe' => null, 'compte_numero' => null, 'effet_debut' => '2018-01-01'],
            ['code' => 'FODEC', 'libelle' => 'FODEC 1 %', 'type' => 'fodec', 'taux' => '1', 'montant_fixe' => null, 'compte_numero' => '4367', 'effet_debut' => '2018-01-01'],
            ['code' => 'TIMBRE', 'libelle' => 'Droit de timbre sur factures', 'type' => 'timbre_fiscal', 'taux' => null, 'montant_fixe' => '1.000', 'compte_numero' => '437', 'effet_debut' => '2022-01-01'],
            ['code' => 'RS_HON', 'libelle' => 'Retenue à la source – honoraires', 'type' => 'retenue_source', 'taux' => '10', 'montant_fixe' => null, 'compte_numero' => '432', 'effet_debut' => '2021-01-01'],
            ['code' => 'RS_LOY', 'libelle' => 'Retenue à la source – loyers', 'type' => 'retenue_source', 'taux' => '10', 'montant_fixe' => null, 'compte_numero' => '432', 'effet_debut' => '2021-01-01'],
            ['code' => 'RS_MAR', 'libelle' => 'Retenue à la source – marchés', 'type' => 'retenue_source', 'taux' => '1.5', 'montant_fixe' => null, 'compte_numero' => '432', 'effet_debut' => '2021-01-01'],
        ];
    }

    /**
     * Opérations de trésorerie copiées dans chaque dossier, avec leur rubrique dans le
     * modèle de flux de référence (méthode directe, codes G1 à G7 de ModelesEtatsSce).
     * Une opération sans rubrique (virements internes) ne produit aucun flux.
     *
     * ⚠ Liste et classement À VÉRIFIER.
     *
     * @return list<array{code: string, libelle: string, rubrique: ?string}>
     */
    public static function operationsTresorerie(): array
    {
        return [
            ['code' => 'ENC_CLI', 'libelle' => 'Encaissements clients', 'rubrique' => 'G1'],
            ['code' => 'DEC_FRS', 'libelle' => 'Paiements fournisseurs', 'rubrique' => 'G2'],
            ['code' => 'DEC_SAL', 'libelle' => 'Salaires et charges sociales', 'rubrique' => 'G2'],
            ['code' => 'DEC_INT', 'libelle' => 'Intérêts payés', 'rubrique' => 'G3'],
            ['code' => 'DEC_IMP', 'libelle' => 'Impôts et taxes payés', 'rubrique' => 'G4'],
            ['code' => 'AUT_EXP', 'libelle' => "Autres flux d'exploitation", 'rubrique' => 'G5'],
            ['code' => 'INV_ACQ', 'libelle' => "Acquisitions d'immobilisations", 'rubrique' => 'G6'],
            ['code' => 'INV_CES', 'libelle' => "Cessions d'immobilisations", 'rubrique' => 'G6'],
            ['code' => 'FIN_CAP', 'libelle' => 'Apports en capital', 'rubrique' => 'G7'],
            ['code' => 'FIN_EMP', 'libelle' => 'Emprunts encaissés', 'rubrique' => 'G7'],
            ['code' => 'FIN_REM', 'libelle' => "Remboursements d'emprunts", 'rubrique' => 'G7'],
            ['code' => 'FIN_DIV', 'libelle' => 'Dividendes versés', 'rubrique' => 'G7'],
            ['code' => 'VIR_INT', 'libelle' => 'Virements internes de trésorerie', 'rubrique' => null],
        ];
    }
}
