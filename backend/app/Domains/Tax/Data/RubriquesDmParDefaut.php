<?php

namespace App\Domains\Tax\Data;

/**
 * Rubriques de la déclaration mensuelle copiées dans chaque dossier.
 *
 * Codes et taux des retenues repris du paramétrage Kompta (F1_1, F1_3, F1_4_x, F1_6, F1_17_x) ;
 * TVA, FODEC, TFP, FOPROLOS et droit de timbre ajoutés. ⚠ À VÉRIFIER (docs/SEEDS_A_VERIFIER.md, § 9).
 *
 * Champs : code, libellé, section, code rapport, ordre, type de montant (compte | paie | fixe),
 * type d'assiette (fixe | retenue_taux | paie | aucune), comptes, sens, signe, taux, code de taux de
 * taxe, rubrique de paie source, rubrique par défaut de ses comptes.
 *
 * @return list<array<string, mixed>>
 */
final class RubriquesDmParDefaut
{
    /** Code de nature de la déclaration employeur des rubriques de retenue (⚠ à vérifier). */
    public const CODES_DE = ['F1_1' => 'A121', 'F1_3' => 'A123', 'F1_4_1' => 'A213-0', 'F1_4_2' => 'A213-0', 'F1_6' => 'A214-1', 'F1_17_1' => 'A513', 'F1_17_2' => 'A514', 'F1_17_4' => 'A514'];

    /** @return list<array<string, mixed>> */
    public static function rubriques(): array
    {
        $r = fn (string $code, string $libelle, string $section, ?string $rapport, int $ordre, string $montant, string $assiette, array $o = []) => [
            'code' => $code, 'libelle' => $libelle, 'section' => $section, 'code_rapport' => $rapport, 'ordre' => $ordre,
            'type_montant' => $montant, 'type_assiette' => $assiette,
            'comptes' => $o['comptes'] ?? null, 'sens' => $o['sens'] ?? 'credit', 'signe' => $o['signe'] ?? 1, 'taux' => $o['taux'] ?? null,
            'taux_taxe_code' => $o['taxe'] ?? null, 'source_paie' => $o['paie'] ?? null, 'par_defaut' => $o['defaut'] ?? false,
            'code_de' => self::CODES_DE[$code] ?? null,
        ];

        return [
            // Retenues à la source
            $r('F1_1', 'Traitements, salaires, pensions et rentes viagères — régime commun', 'retenue', '1', 10, 'paie', 'paie', ['paie' => 'IRPP']),
            $r('F1_3', 'Contribution sociale de solidarité', 'retenue', '3', 20, 'paie', 'paie', ['paie' => 'CSS']),
            $r('F1_4_1', 'Commissions, courtages, loyers, rémunérations non commerciales — personnes physiques', 'retenue', '4.1', 30, 'compte', 'fixe', ['comptes' => ['432'], 'taxe' => 'RS_LOY']),
            $r('F1_4_2', 'Commissions, courtages, loyers, rémunérations non commerciales — personnes morales', 'retenue', '4.2', 31, 'fixe', 'fixe'),
            $r('F1_6', 'Honoraires (régime réel) et rémunérations des artistes et créateurs', 'retenue', '6', 40, 'compte', 'retenue_taux', ['comptes' => ['432'], 'taux' => '5', 'taxe' => 'RS_HON', 'defaut' => true]),
            $r('F1_17_1', 'Acquisitions ≥ 1 000 DT TTC — établissements soumis à l’IS à 15 %', 'retenue', '17.1', 50, 'compte', 'retenue_taux', ['comptes' => ['432'], 'taux' => '1']),
            $r('F1_17_2', 'Acquisitions ≥ 1 000 DT TTC — taux de 0,5 %', 'retenue', '17.2', 51, 'compte', 'retenue_taux', ['comptes' => ['432'], 'taux' => '0.5']),
            $r('F1_17_4', 'Acquisitions ≥ 1 000 DT TTC — taux de 1,5 %', 'retenue', '17.4', 52, 'compte', 'retenue_taux', ['comptes' => ['432'], 'taux' => '1.5', 'taxe' => 'RS_MAR']),
            // TVA
            $r('TVA_COL', 'TVA collectée', 'tva', null, 100, 'compte', 'aucune', ['comptes' => ['43667'], 'defaut' => true]),
            $r('TVA_DED_IMMO', 'TVA déductible sur immobilisations', 'tva', null, 110, 'compte', 'aucune', ['comptes' => ['43661'], 'sens' => 'debit', 'signe' => -1, 'defaut' => true]),
            $r('TVA_DED_ABS', 'TVA déductible sur autres biens et services', 'tva', null, 111, 'compte', 'aucune', ['comptes' => ['43662'], 'sens' => 'debit', 'signe' => -1, 'defaut' => true]),
            // Autres taxes
            $r('FODEC', 'FODEC', 'taxe', null, 200, 'compte', 'aucune', ['comptes' => ['4367'], 'defaut' => true]),
            $r('TFP', 'Taxe de formation professionnelle', 'taxe', null, 210, 'paie', 'paie', ['paie' => 'TFP']),
            $r('FOPROLOS', 'FOPROLOS', 'taxe', null, 211, 'paie', 'paie', ['paie' => 'FOPROLOS']),
            $r('TIMBRE', 'Droit de timbre', 'taxe', null, 220, 'compte', 'aucune', ['comptes' => ['437'], 'defaut' => true]),
        ];
    }
}
