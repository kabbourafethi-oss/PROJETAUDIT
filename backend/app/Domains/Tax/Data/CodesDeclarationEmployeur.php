<?php

namespace App\Domains\Tax\Data;

/**
 * Nomenclature de la déclaration employeur, reprise de Kompta (« nouveau cahier des charges ») :
 *  - CODES : codes de nature des lignes d'annexes (A1xx = annexe I … A6xx = annexe VI), taux par
 *    défaut pour une personne physique et une personne morale (en %) ;
 *  - RECAPITULATIF : lignes decemp01 à decemp49 du récapitulatif, taux légal en % (Kompta l'affiche
 *    sur 5 chiffres : 02000 = 20,00 %).
 *
 * ⚠ À VÉRIFIER (docs/SEEDS_A_VERIFIER.md, § 9b) : taux, et rattachement des rubriques DM aux codes.
 */
final class CodesDeclarationEmployeur
{
    public const ANNEXES = [
        1 => 'Annexe I — Traitements, salaires, pensions et rentes viagères',
        2 => 'Annexe II — Honoraires, commissions, courtages, loyers, revenus de capitaux mobiliers et rémunérations résidents',
        3 => 'Annexe III — Intérêts',
        4 => 'Annexe IV — Montants servis aux non-résidents',
        5 => 'Annexe V — Montants ≥ 1 000 D (marchés, acquisitions) et retenues de TVA',
        6 => 'Annexe VI — Ristournes, avances sur ventes et montants perçus en espèces',
    ];

    public const NATURES = ['personne_physique' => 'Personne physique', 'salarie' => 'Salarié', 'personne_morale' => 'Personne morale'];

    public const TYPES_IDENTIFIANT = [
        'matricule_fiscal' => 'Matricule fiscal',
        'cin' => 'C.I.N',
        'carte_sejour' => 'Carte de séjour',
        'non_resident' => 'Identifiant des personnes non domiciliées ni établies en Tunisie',
    ];

    /** @var array<string, array{0: string, 1: string, 2: string}> code → [libellé, taux PP, taux PM] */
    public const CODES = [
        'A121' => ['Traitements, salaires, pensions et rentes viagères ayant subi une retenue à la source selon le régime commun', '0', '0'],
        'A122' => ['Traitements, salaires, rémunérations, primes et autres avantages en nature payés aux étrangers', '0', '0'],
        'A123' => ['Contribution sociale de solidarité due sur les traitements, salaires, rémunérations, indemnités', '0', '0'],
        'A213-0' => ['Honoraires, commissions, courtages, loyers, rémunérations de la performance dans la prestation et rémunérations des activités non commerciales servis à des personnes résidentes et établies', '10', '10'],
        'A213-1' => ['Commissions des distributeurs agréés des opérateurs téléphoniques servies à des personnes physiques', '0', '0'],
        'A213-2' => ['Commissions des distributeurs agréés des opérateurs téléphoniques servies à des personnes morales', '1', '1'],
        'A214-0' => ['Honoraires servis aux personnes physiques non soumises au régime réel', '10', '10'],
        'A214-1' => ['Honoraires servis aux personnes morales soumises à l’IS, aux groupements et sociétés de personnes et assimilés et aux personnes physiques soumises au régime réel', '3', '3'],
        'A215-0' => ['Rémunérations et primes des membres des conseils, directoires et comités des sociétés servies aux personnes physiques résidentes', '20', '20'],
        'A215-1' => ['Rémunérations et primes des membres des conseils, directoires et comités des sociétés servies aux personnes morales résidentes', '20', '20'],
        'A215-2' => ['Dividendes : actions et parts sociales servies aux personnes physiques résidentes', '10', '10'],
        'A215-3' => ['Dividendes : actions et parts sociales servies à des personnes physiques et morales non résidentes', '10', '10'],
        'A216' => ['Rémunérations payées aux salariés et non-salariés pour un travail occasionnel ou accidentel en dehors de leur activité principale', '15', '15'],
        'A217' => ['Plus-value immobilière (prix de l’immeuble déclaré dans l’acte) pour les résidents', '0', '0'],
        'A218' => ['Loyers des hôtels servis aux personnes morales soumises à l’IS, groupements et sociétés de personnes et personnes physiques au régime réel', '5', '5'],
        'A219' => ['Rémunérations servies aux artistes et créateurs', '5', '5'],
        'A220' => ['Retenues sur la TVA au titre des montants ≥ 1 000 D TTC payés par les entreprises et établissements publics', '10', '10'],
        'A221' => ['Montant des retenues opérées', '10', '10'],
        'A222' => ['Montant net servi', '15', '15'],
        'A311' => ['Intérêts des prêts payés aux établissements bancaires non établis en Tunisie', '10', '10'],
        'A312' => ['Intérêts des comptes spéciaux d’épargne ouverts auprès des banques et de la CENT', '20', '20'],
        'A313' => ['Intérêts des autres capitaux mobiliers servis aux résidents', '20', '20'],
        'A314' => ['Intérêts des prêts payés aux établissements bancaires non établis en Tunisie', '10', '10'],
        'A412' => ['Commissions, courtages, loyers et rémunérations servis aux personnes morales non domiciliées ni établies en Tunisie', '15', '15'],
        'A413' => ['Commissions, courtages, loyers et rémunérations servis aux personnes physiques non domiciliées ni établies en Tunisie', '15', '15'],
        'A414' => ['Honoraires, commissions et montants servis aux non-résidents établis ne déposant pas la déclaration d’existence', '20', '20'],
        'A415' => ['Honoraires des non-résidents établis réalisant des travaux de construction, de montage ou des services connexes (≤ 6 mois) — taux', '20', '20'],
        'A416' => ['Honoraires des non-résidents établis réalisant des travaux de construction, de montage ou des services connexes (≤ 6 mois) — montant', '0', '0'],
        'A420' => ['Plus-value de cession d’actions, de parts sociales ou de parts de fonds par des personnes morales non établies et non domiciliées', '20', '20'],
        'A420-1' => ['Plus-value de cession d’actions, de parts sociales ou de parts de fonds par des personnes physiques non établies et non résidentes', '10', '10'],
        'A422' => ['Revenus des valeurs mobilières (y compris jetons de présence, rémunérations des conseils, actions et parts sociales)', '15', '15'],
        'A423' => ['Montants servis aux non-résidents établis résidant dans un État à régime fiscal privilégié, sans déclaration d’existence', '25', '25'],
        'A424' => ['Opérations avec des personnes sans établissement en Tunisie : retenue de TVA à 100 %', '100', '100'],
        'A425' => ['Revenus des autres capitaux mobiliers servis aux personnes morales non résidentes', '20', '20'],
        'A426' => ['Revenus des autres capitaux mobiliers servis aux personnes physiques non résidentes', '20', '20'],
        'A427' => ['Rémunérations et primes des membres des conseils, directoires et comités servies aux personnes morales non résidentes', '20', '20'],
        'A428' => ['Rémunérations et primes des membres des conseils, directoires et comités servies aux personnes physiques non résidentes', '20', '20'],
        'A512' => ['Montants ≥ 1 000 D TTC payés au titre des opérations d’export et des ventes des entreprises soumises à l’IS au taux de 10 %', '0', '0'],
        'A513' => ['Acquisitions de marchandises, matériels, équipements et services ≥ 1 000 D TTC auprès d’entreprises soumises à l’IS de 20 %', '1', '1'],
        'A514' => ['Montants ≥ 1 000 D TTC payés au titre des autres opérations', '0', '0'],
        'A516' => ['Montants ≥ 1 000 D TTC payés par les entreprises et établissements publics et soumis à la retenue au titre de la TVA', '25', '25'],
        'A517' => ['Montants TTC payés par les prestataires de livraison aux vendeurs en ligne ou audiovisuels sans carte d’identification fiscale', '30', '30'],
        'A612' => ['Type de ristournes', '0', '0'],
        'A613' => ['Montants des ristournes commerciales et non commerciales servies', '0', '0'],
        'A615' => ['Avance due sur les ventes aux personnes physiques soumises à l’impôt sur le revenu selon le régime forfaitaire', '1', '1'],
        'A617' => ['Revenus des jeux de pari, de hasard et de loterie', '25', '25'],
        'A619' => ['Ventes des entreprises industrielles et de commerce aux intervenants de la distribution ne dépassant pas 20 000 D par an', '1', '1'],
        'A620' => ['Montants perçus en espèces au titre des marchandises vendues et services rendus', '0', '0'],
        'A622' => ['Avance due sur les ventes des fabricants et embouteilleurs de vin, de bière et de boissons alcoolisées', '5', '5'],
    ];

    /** @var array<string, array{0: string, 1: ?string}> code → [libellé, taux %] */
    public const RECAPITULATIF = [
        'decemp01' => ['Traitements, salaires, pensions et rentes viagères (régime commun)', '0'],
        'decemp02' => ['Traitements, salaires, rémunérations, primes et avantages en nature payés aux étrangers', '20'],
        'decemp03' => ['Contribution sociale de solidarité sur les traitements, salaires, rémunérations, indemnités', null],
        'decemp04' => ['Commissions, courtages, loyers et rémunérations des activités non commerciales — personnes physiques résidentes et établies', '10'],
        'decemp05' => ['Commissions, courtages, loyers et rémunérations des activités non commerciales — personnes morales résidentes et établies', '10'],
        'decemp06' => ['Commissions, courtages, loyers et rémunérations — personnes physiques non domiciliées ni établies', '15'],
        'decemp07' => ['Commissions, courtages, loyers et rémunérations — personnes morales non domiciliées ni établies', '15'],
        'decemp08' => ['Honoraires — personnes physiques non soumises au régime réel', '10'],
        'decemp09' => ['Honoraires — personnes morales soumises à l’IS, groupements, sociétés de personnes et personnes physiques au régime réel', '3'],
        'decemp10' => ['Rémunérations servies aux artistes et créateurs', '5'],
        'decemp11' => ['Rémunérations d’un travail occasionnel ou accidentel en dehors de l’activité principale', '5'],
        'decemp12' => ['Rémunérations de la performance dans la prestation de services pour le compte d’autrui', '10'],
        'decemp13' => ['Intérêts des comptes spéciaux d’épargne, prêts budgétaires, bons du trésor et prêts nationaux', '20'],
        'decemp14' => ['Revenus des autres capitaux mobiliers — personnes physiques résidentes', '20'],
        'decemp15' => ['Revenus des autres capitaux mobiliers — personnes morales résidentes', '20'],
        'decemp16' => ['Revenus des autres capitaux mobiliers — personnes physiques non résidentes', '20'],
        'decemp17' => ['Revenus des autres capitaux mobiliers — personnes morales non résidentes', '20'],
        'decemp18' => ['Actions et parts sociales — personnes physiques résidentes', '10'],
        'decemp19' => ['Actions et parts sociales — personnes physiques et morales non résidentes', '10'],
        'decemp20' => ['Rémunérations des membres des conseils, directoires et comités — personnes physiques résidentes', '20'],
        'decemp21' => ['Rémunérations des membres des conseils, directoires et comités — personnes morales résidentes', '20'],
        'decemp22' => ['Rémunérations des membres des conseils, directoires et comités — personnes physiques non résidentes', '20'],
        'decemp23' => ['Rémunérations des membres des conseils, directoires et comités — personnes morales non résidentes', '20'],
        'decemp24' => ['Rémunérations d’un travail occasionnel ou accidentel en dehors de l’activité principale', '15'],
        'decemp25' => ['Intérêts des prêts payés aux établissements bancaires non établis en Tunisie', '10'],
        'decemp26' => ['Plus-value immobilière — résidents et établis', '2.5'],
        'decemp27' => ['Plus-value immobilière — personnes physiques non résidentes et non établies', '2.5'],
        'decemp28' => ['Plus-value immobilière — personnes morales non établies (immeubles, droits sociaux de sociétés civiles immobilières)', '10'],
        'decemp29' => ['Acquisitions ≥ 1 000 D TTC — entreprises soumises à l’IS de 20 %', '10'],
        'decemp30' => ['Acquisitions ≥ 1 000 D TTC — entreprises soumises à l’IS de 10 %', '0.5'],
        'decemp31' => ['Acquisitions ≥ 1 000 D TTC — entreprises unipersonnelles bénéficiant de la déduction des deux tiers', '0.5'],
        'decemp32' => ['Acquisitions ≥ 1 000 D TTC — autres entreprises', '0.5'],
        'decemp33' => ['Montants ≥ 1 000 D TTC payés par l’État, les collectivités locales, les établissements et entreprises publics', '25'],
        'decemp34' => ['Retenue de TVA sur les opérations avec des personnes sans établissement en Tunisie', '100'],
        'decemp35' => ['Non-résidents établis : travaux de construction, montage, contrôle ou autres services (≤ 6 mois)', '0'],
        'decemp36' => ['Non-résidents établis sans déclaration d’existence — régime fiscal privilégié', '25'],
        'decemp37' => ['Non-résidents établis sans déclaration d’existence — autres établissements stables', '15'],
        'decemp38' => ['Avance sur les ventes aux personnes physiques au régime forfaitaire', '1'],
        'decemp39' => ['Avance sur les ventes des fabricants et embouteilleurs de vin, de bière et de boissons alcoolisées', '5'],
        'decemp40' => ['Plus-value de cession de titres — personnes physiques non établies et non résidentes', '10'],
        'decemp41' => ['Plus-value de cession de titres — personnes morales non établies et non résidentes', '15'],
        'decemp42' => ['Autres rémunérations — personnes physiques non établies et non domiciliées', '15'],
        'decemp43' => ['Autres rémunérations — personnes morales non établies et non domiciliées', '15'],
        'decemp44' => ['Rémunérations ou revenus servis à des résidents d’un État à régime fiscal privilégié', '25'],
        'decemp45' => ['Commissions des distributeurs agréés des opérateurs téléphoniques — personnes physiques', '1.5'],
        'decemp46' => ['Commissions des distributeurs agréés des opérateurs téléphoniques — personnes morales', '1'],
        'decemp47' => ['Revenus des jeux de pari, de hasard et de loterie', '25'],
        'decemp48' => ['Impôt dû sur les ventes aux intervenants de la distribution ne dépassant pas 20 000 D par an', '3'],
        'decemp49' => ['Montants payés par les prestataires de livraison aux vendeurs en ligne sans carte d’identification fiscale', '3'],
    ];

    public static function annexe(string $code): ?int
    {
        return isset(self::CODES[$code]) ? (int) $code[1] : null;
    }
}
