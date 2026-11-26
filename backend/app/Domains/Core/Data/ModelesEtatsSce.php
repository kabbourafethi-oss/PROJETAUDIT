<?php

namespace App\Domains\Core\Data;

/**
 * Modèles d'états financiers SCE (loi 96-112) par défaut.
 *
 * ⚠ À FAIRE VÉRIFIER PAR UN EXPERT-COMPTABLE (docs/SEEDS_A_VERIFIER.md) : intitulés et
 *   affectation des comptes aux rubriques. Règle de construction : chaque compte des classes
 *   1 à 7 du plan par défaut appartient à exactement une rubrique de chaque état, ce qui
 *   garantit un bilan équilibré et un résultat identique dans le bilan et l'état de résultat.
 *
 * Rappel du mini-langage (voir Plages) : « 22:23, 282 » ; « 41(D) » = comptes à solde débiteur.
 * Les comptes d'amortissement / provision ont un solde créditeur : on les AJOUTE au brut
 * (leur solde négatif réduit la valeur nette).
 */
final class ModelesEtatsSce
{
    /**
     * @return list<array{code: string, libelle: string, type: string, comptes_tresorerie?: string, rubriques: list<array<string, mixed>>}>
     */
    public static function modeles(): array
    {
        // [code, libellé, niveau, type, sens, plages|formule, gras]
        $r = function (array $lignes): array {
            $sortie = [];
            foreach ($lignes as $i => [$code, $libelle, $niveau, $type, $sens, $def, $gras]) {
                $sortie[] = [
                    'ordre' => $i + 1, 'code' => $code, 'libelle' => $libelle, 'niveau' => $niveau, 'type' => $type, 'sens' => $sens,
                    'plages' => $type === 'total' || $type === 'titre' ? null : $def,
                    'formule' => $type === 'total' ? $def : null,
                    'gras' => $gras,
                ];
            }

            return $sortie;
        };

        return [
            [
                'code' => 'BILAN_ACTIF', 'libelle' => 'Bilan — actifs', 'type' => 'bilan_actif',
                'rubriques' => $r([
                    ['T1', 'ACTIFS NON COURANTS', 0, 'titre', 'debit', null, true],
                    ['AC1', 'Immobilisations incorporelles (nettes)', 2, 'solde', 'debit', '20:21, 281', false],
                    ['AC2', 'Immobilisations corporelles (nettes)', 2, 'solde', 'debit', '22:23, 282', false],
                    ['AC3', 'Immobilisations financières (nettes)', 2, 'solde', 'debit', '24:27, 29', false],
                    ['ACN', 'Total des actifs non courants', 1, 'total', 'debit', 'AC1+AC2+AC3', true],
                    ['T2', 'ACTIFS COURANTS', 0, 'titre', 'debit', null, true],
                    ['AC4', 'Stocks (nets)', 2, 'solde', 'debit', '3', false],
                    ['AC5', 'Clients et comptes rattachés (nets)', 2, 'solde', 'debit', '41(D), 49', false],
                    ['AC6', 'Autres actifs courants', 2, 'solde', 'debit', '40(D), 42(D), 43(D), 44(D), 45(D), 46(D), 47(D), 48(D)', false],
                    ['AC7', 'Placements et autres actifs financiers', 2, 'solde', 'debit', '50(D), 51(D), 52(D)', false],
                    ['AC8', 'Liquidités et équivalents de liquidités', 2, 'solde', 'debit', '53(D), 54(D), 58(D)', false],
                    ['ACC', 'Total des actifs courants', 1, 'total', 'debit', 'AC4+AC5+AC6+AC7+AC8', true],
                    ['ACT', 'TOTAL DES ACTIFS', 0, 'total', 'debit', 'ACN+ACC', true],
                ]),
            ],
            [
                'code' => 'BILAN_PASSIF', 'libelle' => 'Bilan — capitaux propres et passifs', 'type' => 'bilan_passif',
                'rubriques' => $r([
                    ['T1', 'CAPITAUX PROPRES', 0, 'titre', 'credit', null, true],
                    ['CP1', 'Capital social', 2, 'solde', 'credit', '10', false],
                    ['CP2', 'Réserves', 2, 'solde', 'credit', '11', false],
                    ['CP3', 'Autres capitaux propres', 2, 'solde', 'credit', '13:14', false],
                    ['CP4', 'Résultats reportés', 2, 'solde', 'credit', '12', false],
                    ['CPA', "Total des capitaux propres avant résultat de l'exercice", 1, 'total', 'credit', 'CP1+CP2+CP3+CP4', true],
                    ['CP5', "Résultat de l'exercice", 2, 'solde', 'credit', '6:7', false],
                    ['CPT', 'Total des capitaux propres avant affectation', 1, 'total', 'credit', 'CPA+CP5', true],
                    ['T2', 'PASSIFS', 0, 'titre', 'credit', null, true],
                    ['T3', 'Passifs non courants', 1, 'titre', 'credit', null, false],
                    ['P1', 'Emprunts', 2, 'solde', 'credit', '16', false],
                    ['P2', 'Autres passifs financiers', 2, 'solde', 'credit', '17:18', false],
                    ['P3', 'Provisions', 2, 'solde', 'credit', '15', false],
                    ['PNC', 'Total des passifs non courants', 1, 'total', 'credit', 'P1+P2+P3', true],
                    ['T4', 'Passifs courants', 1, 'titre', 'credit', null, false],
                    ['P4', 'Fournisseurs et comptes rattachés', 2, 'solde', 'credit', '40(C)', false],
                    ['P5', 'Autres passifs courants', 2, 'solde', 'credit', '41(C), 42(C), 43(C), 44(C), 45(C), 46(C), 47(C), 48(C)', false],
                    ['P6', 'Concours bancaires et autres passifs financiers', 2, 'solde', 'credit', '50(C), 51(C), 52(C), 53(C), 54(C), 58(C)', false],
                    ['PC', 'Total des passifs courants', 1, 'total', 'credit', 'P4+P5+P6', true],
                    ['PT', 'Total des passifs', 1, 'total', 'credit', 'PNC+PC', true],
                    ['CPP', 'TOTAL DES CAPITAUX PROPRES ET DES PASSIFS', 0, 'total', 'credit', 'CPT+PT', true],
                ]),
            ],
            [
                'code' => 'RESULTAT', 'libelle' => 'État de résultat (modèle de référence)', 'type' => 'resultat',
                'rubriques' => $r([
                    ['T1', "PRODUITS D'EXPLOITATION", 0, 'titre', 'credit', null, true],
                    ['R1', 'Revenus', 2, 'mouvement', 'credit', '70', false],
                    ['R2', 'Production immobilisée', 2, 'mouvement', 'credit', '72', false],
                    ['R3', "Autres produits d'exploitation", 2, 'mouvement', 'credit', '71, 74, 79', false],
                    ['RPE', "Total des produits d'exploitation", 1, 'total', 'credit', 'R1+R2+R3', true],
                    ['T2', "CHARGES D'EXPLOITATION", 0, 'titre', 'debit', null, true],
                    ['R4', 'Achats de marchandises consommés', 2, 'mouvement', 'debit', '607', false],
                    ['R5', "Achats d'approvisionnements consommés", 2, 'mouvement', 'debit', '600:606, 608:609', false],
                    ['R6', 'Charges de personnel', 2, 'mouvement', 'debit', '64', false],
                    ['R7', 'Dotations aux amortissements et aux provisions', 2, 'mouvement', 'debit', '68', false],
                    ['R8', "Autres charges d'exploitation", 2, 'mouvement', 'debit', '61:62, 66', false],
                    ['RCE', "Total des charges d'exploitation", 1, 'total', 'debit', 'R4+R5+R6+R7+R8', true],
                    ['RE', "RÉSULTAT D'EXPLOITATION", 0, 'total', 'credit', 'RPE-RCE', true],
                    ['R9', 'Charges financières nettes', 2, 'mouvement', 'debit', '65, 75', false],
                    ['R10', 'Autres gains ordinaires', 2, 'mouvement', 'credit', '73, 78', false],
                    ['R11', 'Autres pertes ordinaires', 2, 'mouvement', 'debit', '63', false],
                    ['RAO', 'Résultat des activités ordinaires avant impôt', 1, 'total', 'credit', 'RE-R9+R10-R11', true],
                    ['R12', 'Impôt sur les bénéfices', 2, 'mouvement', 'debit', '69', false],
                    ['RAI', 'Résultat des activités ordinaires après impôt', 1, 'total', 'credit', 'RAO-R12', true],
                    ['R13', 'Éléments extraordinaires (gains − pertes)', 2, 'mouvement', 'credit', '67, 77', false],
                    ['RN', "RÉSULTAT NET DE L'EXERCICE", 0, 'total', 'credit', 'RAI+R13', true],
                ]),
            ],
            [
                'code' => 'FLUX_AUTORISE', 'libelle' => 'État des flux de trésorerie — modèle autorisé (méthode indirecte)', 'type' => 'flux',
                'comptes_tresorerie' => '53, 54, 58',
                'rubriques' => $r([
                    ['T1', "Flux de trésorerie liés à l'exploitation", 0, 'titre', 'credit', null, true],
                    ['F1', 'Résultat net', 2, 'mouvement', 'credit', '6:7', false],
                    ['F2', 'Amortissements et provisions (dotations nettes des reprises)', 2, 'mouvement', 'debit', '68, 78', false],
                    ['F3', 'Variation des stocks', 2, 'variation', 'credit', '31:38', false],
                    ['F4', 'Variation des créances clients', 2, 'variation', 'credit', '41', false],
                    ['F5', 'Variation des autres actifs et passifs courants', 2, 'variation', 'credit', '42:48', false],
                    ['F6', 'Variation des fournisseurs', 2, 'variation', 'credit', '40', false],
                    ['FE', "Flux de trésorerie provenant de l'exploitation", 1, 'total', 'credit', 'F1+F2+F3+F4+F5+F6', true],
                    ['T2', "Flux de trésorerie liés aux activités d'investissement", 0, 'titre', 'credit', null, true],
                    ['F7', 'Acquisitions et cessions d’immobilisations', 2, 'variation', 'credit', '20:27', false],
                    ['FI', "Flux de trésorerie affectés aux activités d'investissement", 1, 'total', 'credit', 'F7', true],
                    ['T3', 'Flux de trésorerie liés aux activités de financement', 0, 'titre', 'credit', null, true],
                    ['F8', 'Capital et autres capitaux propres', 2, 'variation', 'credit', '10:11, 13:14', false],
                    ['F9', 'Résultats reportés et dividendes', 2, 'variation', 'credit', '12', false],
                    ['F10', 'Emprunts et autres passifs financiers', 2, 'variation', 'credit', '16:18, 50:52', false],
                    ['FF', 'Flux de trésorerie provenant des activités de financement', 1, 'total', 'credit', 'F8+F9+F10', true],
                    ['FV', 'VARIATION DE TRÉSORERIE', 0, 'total', 'credit', 'FE+FI+FF', true],
                    ['FD', "Trésorerie au début de l'exercice", 1, 'tresorerie_debut', 'debit', null, false],
                    ['FC', "Trésorerie à la clôture de l'exercice", 1, 'tresorerie_fin', 'debit', null, true],
                ]),
            ],
            [
                'code' => 'FLUX_REFERENCE', 'libelle' => 'État des flux de trésorerie — modèle de référence (méthode directe)', 'type' => 'flux',
                'comptes_tresorerie' => '53, 54, 58',
                'rubriques' => $r([
                    ['T1', "Flux de trésorerie liés à l'exploitation", 0, 'titre', 'credit', null, true],
                    ['G1', 'Encaissements reçus des clients', 2, 'tresorerie', 'credit', '41, 70:72', false],
                    ['G2', 'Sommes versées aux fournisseurs et au personnel', 2, 'tresorerie', 'credit', '3, 40, 42, 60:62, 64', false],
                    ['G3', 'Intérêts payés', 2, 'tresorerie', 'credit', '65', false],
                    ['G4', 'Impôts et taxes payés', 2, 'tresorerie', 'credit', '43:44, 66, 69', false],
                    ['G5', "Autres flux liés à l'exploitation", 2, 'tresorerie', 'credit', '45:49, 63, 67:68, 73:79', false],
                    ['GE', "Flux de trésorerie provenant de l'exploitation", 1, 'total', 'credit', 'G1+G2+G3+G4+G5', true],
                    ['T2', "Flux de trésorerie liés aux activités d'investissement", 0, 'titre', 'credit', null, true],
                    ['G6', 'Décaissements et encaissements sur immobilisations', 2, 'tresorerie', 'credit', '2', false],
                    ['GI', "Flux de trésorerie affectés aux activités d'investissement", 1, 'total', 'credit', 'G6', true],
                    ['T3', 'Flux de trésorerie liés aux activités de financement', 0, 'titre', 'credit', null, true],
                    ['G7', 'Capitaux, emprunts et dividendes', 2, 'tresorerie', 'credit', '1, 50:52', false],
                    ['GF', 'Flux de trésorerie provenant des activités de financement', 1, 'total', 'credit', 'G7', true],
                    ['GV', 'VARIATION DE TRÉSORERIE', 0, 'total', 'credit', 'GE+GI+GF', true],
                    ['GD', "Trésorerie au début de l'exercice", 1, 'tresorerie_debut', 'debit', null, false],
                    ['GC', "Trésorerie à la clôture de l'exercice", 1, 'tresorerie_fin', 'debit', null, true],
                ]),
            ],
        ];
    }
}
