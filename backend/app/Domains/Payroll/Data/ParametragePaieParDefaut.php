<?php

namespace App\Domains\Payroll\Data;

/**
 * Paramétrage de paie copié dans chaque dossier (et taux sociaux copiés dans chaque cabinet).
 *
 * ⚠ Valeurs de départ À VÉRIFIER par un expert (voir docs/SEEDS_A_VERIFIER.md, section 8) :
 * taux CNSS, barème IRPP, CSS, déductions et plafond des frais professionnels. Tout est
 * modifiable depuis l'interface ; le moteur ne contient aucun taux.
 */
final class ParametragePaieParDefaut
{
    /**
     * Taux sociaux datés, alignés sur le paramétrage de Kompta :
     *  - jusqu'au 31/12/2024 : 9,18 % / 16,57 % (barème CNSS du 01/07/2009, paie-tunisie.com) ;
     *  - depuis le 01/01/2025 : 9,68 % / 17,07 % (Kompta, opérande TAUX-CNSS-SAL-25 et taux sociaux).
     * Taux du régime Karama et de la CAVIS repris des taux sociaux de Kompta.
     *
     * @return list<array{code: string, libelle: string, taux_salarial: string, taux_patronal: string, effet_debut: string, effet_fin?: string}>
     */
    public static function tauxSociaux(): array
    {
        return [
            ['code' => 'CNSS_RG', 'libelle' => 'CNSS régime général', 'taux_salarial' => '9.18', 'taux_patronal' => '16.57', 'effet_debut' => '2009-07-01', 'effet_fin' => '2024-12-31'],
            ['code' => 'CNSS_RG', 'libelle' => 'CNSS régime général', 'taux_salarial' => '9.68', 'taux_patronal' => '17.07', 'effet_debut' => '2025-01-01'],
            ['code' => 'CNSS_KARAMA', 'libelle' => 'CNSS dispositif Karama', 'taux_salarial' => '0', 'taux_patronal' => '1.5', 'effet_debut' => '2025-01-01'],
            ['code' => 'CNSS_CIVP', 'libelle' => 'CNSS avant CIVP', 'taux_salarial' => '9.68', 'taux_patronal' => '1', 'effet_debut' => '2025-01-01'],
            ['code' => 'CNSS_CAVIS', 'libelle' => 'CNSS CAVIS', 'taux_salarial' => '3', 'taux_patronal' => '6', 'effet_debut' => '2025-01-01'],
            ['code' => 'FOPROLOS', 'libelle' => 'FOPROLOS', 'taux_salarial' => '0', 'taux_patronal' => '1', 'effet_debut' => '2018-01-01'],
        ];
    }

    /**
     * Modèle d'intégration comptable : [source, compte débité, compte crédité, libellé].
     * Charges : salaires 640, charges sociales 647, TFP/FOPROLOS 661 ; dettes : CNSS 453,
     * retenues IRPP/CSS 432, TFP/FOPROLOS 437, avances 421, rémunérations dues 425.
     *
     * @return list<array{0: string, 1: ?string, 2: ?string, 3: string}>
     */
    public static function integration(): array
    {
        return [
            ['SAL_BASE', '640', null, 'Salaires'],
            ['SAL_HORAIRE', '640', null, 'Salaires horaires'],
            ['HS_125', '640', null, 'Heures supplémentaires'],
            ['HS_175', '640', null, 'Heures supplémentaires'],
            ['PRIME_PRES', '640', null, 'Primes'],
            ['PRIME_REND', '640', null, 'Primes'],
            ['IND_TRANSPORT', '640', null, 'Indemnités de transport'],
            ['ABSENCE', null, '640', 'Retenues pour absence'],
            ['CNSS', null, '453', 'CNSS part salariale'],
            ['IRPP', null, '432', 'Retenue IRPP'],
            ['CSS', null, '432', 'Contribution sociale de solidarité'],
            ['AVANCE', null, '421', 'Avances sur salaires'],
            ['PRET', null, '421', 'Remboursement de prêts au personnel'],
            ['PRIME_TRSP', '640', null, 'Primes'],
            ['PRIME_RESP', '640', null, 'Primes'],
            ['PRIME_PEDA', '640', null, 'Primes'],
            ['PRIME_PROD', '640', null, 'Primes'],
            ['PRIME_SPEC', '640', null, 'Primes'],
            ['PRIME_13', '640', null, 'Prime de 13e mois'],
            ['RAPPEL', '640', null, 'Rappels'],
            ['CONGE_PAYE', '640', null, 'Congés payés'],
            ['HEURES_NUIT', '640', null, 'Heures de nuit'],
            ['JOUR_FERIE', '640', null, 'Jours fériés'],
            ['JOUR_FERIE_TRAV', '640', null, 'Jours fériés travaillés'],
            ['STC', '640', null, 'Solde de tout compte'],
            ['CNSS_PAT', '647', '453', 'CNSS part patronale'],
            ['ACC_TRAV', '647', '453', 'Accident de travail'],
            ['TFP', '661', '437', 'TFP'],
            ['FOPROLOS', '661', '437', 'FOPROLOS'],
            ['NET', null, '425', 'Net à payer'],
        ];
    }

    /** @return list<array{code: string, libelle: string}> conventions sectorielles (grilles à saisir) */
    public static function conventions(): array
    {
        return [
            ['code' => 'CADRE', 'libelle' => 'Convention collective cadre'],
            ['code' => 'COMMERCE', 'libelle' => 'Commerce de gros, demi-gros et détail'],
            ['code' => 'BTP', 'libelle' => 'Bâtiment et travaux publics'],
            ['code' => 'HOTELLERIE', 'libelle' => 'Hôtels classés touristiques et établissements similaires'],
            ['code' => 'CAFES_RESTO', 'libelle' => 'Cafés, bars, restaurants et établissements similaires'],
            ['code' => 'TEXTILE', 'libelle' => 'Textile'],
            ['code' => 'ENSEIGNEMENT', 'libelle' => 'Enseignement privé'],
            ['code' => 'CLINIQUES', 'libelle' => 'Cliniques privées'],
            ['code' => 'PHARMACIES', 'libelle' => "Pharmacies d'officine"],
            ['code' => 'TRANSPORT_MARCH', 'libelle' => 'Transport routier de marchandises'],
        ];
    }

    /** @return list<array{code: string, libelle: string}> */
    public static function memos(): array
    {
        return [
            ['code' => 'BRUT', 'libelle' => 'Éléments du brut'],
            ['code' => 'COTISATION', 'libelle' => 'Cotisations sociales'],
            ['code' => 'IMPOT', 'libelle' => 'Impôt sur le revenu'],
            ['code' => 'TRANCHE', 'libelle' => 'Barèmes à tranches'],
        ];
    }

    /** @return array<string, list<string>> */
    public static function listes(): array
    {
        return [
            'type_contrat' => ['CDI', 'CDD', 'CIVP', 'Karama', 'Stage'],
            'motif_depart' => ['Démission', 'Licenciement', 'Fin de contrat', 'Retraite'],
            'nature_absence' => ['Congé payé', 'Maladie', 'Absence non justifiée', 'Congé sans solde'],
        ];
    }

    /**
     * Opérandes : [code, libellé, type, mémo, définition, effet_debut?].
     *
     * Chaîne de l'IRPP (les deux modes de Kompta) :
     *  - mensuel : base annuelle = net imposable du mois × mois de référence ; IRPP du mois = IRPP annuel ÷ mois de référence ;
     *  - ajusté  : base annuelle = imposable des mois validés + imposable du mois × mois restants ;
     *              IRPP du mois = (IRPP annuel − IRPP déjà retenu) ÷ mois restants (régularisation lissée).
     *  assiette = base annuelle − frais professionnels (10 %, plafond 2 000) − déductions familiales.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: array<string, mixed>, 5?: string, 6?: string}>
     */
    public static function operandes(): array
    {
        $calc = fn (array $lignes, int|string|null $arrondi = 3) => ['lignes' => array_map(fn ($l) => ['op' => $l[0], 'valeur' => $l[1]], $lignes), 'arrondi' => $arrondi];
        $si = fn (string $g, string $cmp, string $d, string $alors, string $sinon) => [
            'conditions' => [['gauche' => $g, 'comparateur' => $cmp, 'droite' => $d, 'lien' => 'ET']], 'alors' => $alors, 'sinon' => $sinon,
        ];

        return [
            // Données du salarié
            ['SALAIRE_BASE', 'Salaire de base', 'salarie', 'BRUT', ['champ' => 'salaire_base']],
            ['TAUX_HORAIRE', 'Taux horaire contractuel', 'salarie', 'BRUT', ['champ' => 'taux_horaire']],
            ['HEURES_MOIS', 'Heures mensuelles', 'salarie', null, ['champ' => 'heures_mensuelles']],
            ['CHEF_FAMILLE', 'Chef de famille (1 = oui)', 'salarie', 'IMPOT', ['champ' => 'chef_famille']],
            ['NB_ENFANTS', 'Enfants à charge (étudiants compris, infirmes exclus)', 'salarie', 'IMPOT', ['champ' => 'enfants_charge']],
            ['NB_ENF_ETUD', 'dont étudiants sans bourse de moins de 25 ans', 'salarie', 'IMPOT', ['champ' => 'enfants_etudiants']],
            ['NB_ENF_HAND', 'Enfants infirmes (quel que soit le rang)', 'salarie', 'IMPOT', ['champ' => 'enfants_handicapes']],

            // Éléments variables du mois
            ['HEURES_TRAV', 'Heures travaillées (paie horaire)', 'saisie', 'BRUT', ['defaut' => '0']],
            ['HS_125', 'Heures supplémentaires à 125 %', 'saisie', 'BRUT', ['defaut' => '0']],
            ['HS_175', 'Heures supplémentaires à 175 %', 'saisie', 'BRUT', ['defaut' => '0']],
            ['JOURS_ABSENCE', "Jours d'absence non payés", 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_PRESENCE', 'Prime de présence', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_RENDEMENT', 'Prime de rendement', 'saisie', 'BRUT', ['defaut' => '0']],
            ['IND_TRANSPORT', 'Indemnité de transport (non soumise)', 'saisie', null, ['defaut' => '0']],
            ['AVANCE', 'Avance sur salaire', 'saisie', null, ['defaut' => '0']],
            // Éléments repris des rubriques Kompta
            ['PRIME_TRANSPORT', 'Prime de transport (soumise)', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_RESPONSABILITE', 'Prime de responsabilité', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_PEDAGOGIQUE', 'Prime pédagogique', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_PRODUCTIVITE', 'Prime de productivité', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_SPECIFIQUE', 'Prime spécifique', 'saisie', 'BRUT', ['defaut' => '0']],
            ['PRIME_13_MOIS', 'Prime de 13e mois', 'saisie', 'BRUT', ['defaut' => '0']],
            ['RAPPEL', 'Rappel de salaire', 'saisie', 'BRUT', ['defaut' => '0']],
            ['JOURS_CONGE', 'Jours de congé payé', 'saisie', 'BRUT', ['defaut' => '0']],
            ['HEURES_NUIT', 'Heures de nuit', 'saisie', 'BRUT', ['defaut' => '0']],
            ['JOURS_FERIES', 'Jours fériés chômés payés', 'saisie', 'BRUT', ['defaut' => '0']],
            ['JOURS_FERIES_TRAV', 'Jours fériés travaillés', 'saisie', 'BRUT', ['defaut' => '0']],
            ['REMB_PRET', 'Remboursement de prêt', 'saisie', null, ['defaut' => '0']],
            ['STC', 'Solde de tout compte', 'saisie', 'BRUT', ['defaut' => '0']],
            ['TAUX_FERIE_TRAV', 'Majoration jour férié travaillé (%)', 'constante', null, ['valeur' => '200']],
            ['NET', 'Net à payer (cumul en cours)', 'cumul', null, ['portee' => 'courant', 'source' => 'net']],

            // Constantes
            ['JOURS_OUVRABLES', 'Jours ouvrables du mois', 'constante', null, ['valeur' => '26']],
            ['TAUX_HS_125', 'Majoration heures sup. 125 %', 'constante', null, ['valeur' => '125']],
            ['TAUX_HS_175', 'Majoration heures sup. 175 %', 'constante', null, ['valeur' => '175']],
            ['TAUX_FRAIS_PRO', 'Frais professionnels (%)', 'constante', 'IMPOT', ['valeur' => '10']],
            ['PLAFOND_FRAIS_PRO', 'Plafond annuel des frais professionnels', 'constante', 'IMPOT', ['valeur' => '2000']],
            ['DEDUC_CHEF', 'Déduction chef de famille', 'constante', 'IMPOT', ['valeur' => '300']],
            ['DEDUC_ENFANT', 'Déduction par enfant à charge', 'constante', 'IMPOT', ['valeur' => '100']],
            ['MAX_ENFANTS', "Nombre maximal d'enfants déductibles", 'constante', 'IMPOT', ['valeur' => '4']],
            ['DEDUC_ETUDIANT', 'Déduction par enfant étudiant', 'constante', 'IMPOT', ['valeur' => '1000']],
            ['DEDUC_HANDICAPE', 'Déduction par enfant handicapé', 'constante', 'IMPOT', ['valeur' => '2000']],

            // Paramètres et taux
            ['MODE_AJUSTE', 'IRPP ajusté (1) ou mensuel (0)', 'parametre', 'IMPOT', ['cle' => 'mode_irpp_ajuste']],
            ['MOIS_REF', 'Nombre de mois de référence', 'parametre', 'IMPOT', ['cle' => 'mois_reference']],
            ['MOIS_RESTANTS', "Mois restants dans l'année (mois en cours compris)", 'parametre', 'IMPOT', ['cle' => 'mois_restants']],
            ['TAUX_AT', 'Taux accident de travail', 'parametre', 'COTISATION', ['cle' => 'taux_accident_travail']],
            ['TAUX_TFP', 'Taux TFP', 'parametre', 'COTISATION', ['cle' => 'taux_tfp']],
            ['CNSS_SAL', 'CNSS part salariale (régime du salarié)', 'taux_social', 'COTISATION', ['code' => 'REGIME', 'part' => 'salarial']],
            ['CNSS_PAT', 'CNSS part patronale (régime du salarié)', 'taux_social', 'COTISATION', ['code' => 'REGIME', 'part' => 'patronal']],
            ['FOPROLOS_PAT', 'FOPROLOS', 'taux_social', 'COTISATION', ['code' => 'FOPROLOS', 'part' => 'patronal']],

            // Cumuls
            ['BRUT', 'Salaire brut (cumul en cours)', 'cumul', 'BRUT', ['portee' => 'courant', 'source' => 'brut']],
            ['IMPOSABLE', 'Net imposable du mois (cumul en cours)', 'cumul', 'IMPOT', ['portee' => 'courant', 'source' => 'imposable']],
            ['CUMUL_IMPOSABLE_ANT', 'Imposable des mois antérieurs validés', 'cumul', 'IMPOT', ['portee' => 'annuel', 'source' => 'imposable']],
            ['CUMUL_IRPP_ANT', 'IRPP déjà retenu dans l’année', 'cumul', 'IMPOT', ['portee' => 'annuel', 'source' => 'R:IRPP']],
            ['CUMUL_CSS_ANT', 'CSS déjà retenue dans l’année', 'cumul', 'IMPOT', ['portee' => 'annuel', 'source' => 'R:CSS']],

            // Calculs intermédiaires
            ['SALAIRE_JOUR', 'Salaire journalier', 'calcul', 'BRUT', $calc([['+', 'SALAIRE_BASE'], ['/', 'JOURS_OUVRABLES']])],
            ['TAUX_HORAIRE_EFF', 'Taux horaire (salaire de base ÷ heures mensuelles)', 'calcul', 'BRUT', $calc([['+', 'SALAIRE_BASE'], ['/', 'HEURES_MOIS']])],
            ['BASE_ANN_MENS', 'Base annuelle — mode mensuel', 'calcul', 'IMPOT', $calc([['+', 'IMPOSABLE'], ['*', 'MOIS_REF']])],
            ['BASE_ANN_AJ', 'Base annuelle — mode ajusté', 'calcul', 'IMPOT', $calc([['+', 'IMPOSABLE'], ['*', 'MOIS_RESTANTS'], ['+', 'CUMUL_IMPOSABLE_ANT']])],
            ['BASE_ANNUELLE', 'Base annuelle imposable', 'test', 'IMPOT', $si('MODE_AJUSTE', '=', '1', 'BASE_ANN_AJ', 'BASE_ANN_MENS')],
            ['FRAIS_PRO_CALC', 'Frais professionnels calculés', 'calcul', 'IMPOT', $calc([['+', 'BASE_ANNUELLE'], ['*', 'TAUX_FRAIS_PRO'], ['/', '100']])],
            ['FRAIS_PRO', 'Frais professionnels retenus (plafonnés)', 'test', 'IMPOT', $si('FRAIS_PRO_CALC', '>', 'PLAFOND_FRAIS_PRO', 'PLAFOND_FRAIS_PRO', 'FRAIS_PRO_CALC')],
            // Art. 40 : 100 DT pour chacun des 4 premiers enfants à charge, portés à 1 000 DT pour un
            // étudiant sans bourse (compté parmi les 4) ; 2 000 DT par enfant infirme, quel que soit son rang.
            ['NB_ENF_ETUD_RET', 'Enfants étudiants retenus (parmi les 4 premiers)', 'test', 'IMPOT', $si('NB_ENF_ETUD', '>', 'MAX_ENFANTS', 'MAX_ENFANTS', 'NB_ENF_ETUD')],
            ['NB_ENF_AUTRES', 'Autres enfants à charge (non étudiants)', 'calcul', 'IMPOT', $calc([['+', 'NB_ENFANTS'], ['-', 'NB_ENF_ETUD']])],
            ['PLACES_ENFANTS', 'Places restantes parmi les 4 premiers enfants', 'calcul', 'IMPOT', $calc([['+', 'MAX_ENFANTS'], ['-', 'NB_ENF_ETUD_RET']])],
            ['NB_ENF_RETENUS', 'Autres enfants retenus pour la déduction', 'test', 'IMPOT', [
                'conditions' => [
                    ['gauche' => 'NB_ENF_AUTRES', 'comparateur' => '<', 'droite' => '0', 'lien' => 'ET'],
                ], 'alors' => '0', 'sinon' => 'NB_ENF_AUTRES_PLAF',
            ]],
            ['NB_ENF_AUTRES_PLAF', 'Autres enfants plafonnés aux places restantes', 'test', 'IMPOT', $si('NB_ENF_AUTRES', '>', 'PLACES_ENFANTS', 'PLACES_ENFANTS', 'NB_ENF_AUTRES')],
            ['DEDUCTIONS', 'Déductions familiales', 'calcul', 'IMPOT', $calc([
                ['+', 'CHEF_FAMILLE'], ['*', 'DEDUC_CHEF'], ['+', 'DED_ENFANTS'], ['+', 'DED_SPECIALES'],
            ])],
            ['DED_ENFANTS', 'Déduction enfants à charge', 'calcul', 'IMPOT', $calc([['+', 'NB_ENF_RETENUS'], ['*', 'DEDUC_ENFANT']])],
            ['DED_SPECIALES', 'Déductions enfants étudiants et infirmes', 'calcul', 'IMPOT', $calc([
                ['+', 'NB_ENF_ETUD_RET'], ['*', 'DEDUC_ETUDIANT'], ['+', 'DED_HANDICAPES'],
            ])],
            ['DED_HANDICAPES', 'Déduction enfants infirmes', 'calcul', 'IMPOT', $calc([['+', 'NB_ENF_HAND'], ['*', 'DEDUC_HANDICAPE']])],
            // Assiette au millime, comme Kompta (ASSIET_IMPO, arrondi 3e décimale). Pour appliquer
            // l'arrondi au dinar supérieur de l'art. 44-I, mettre l'arrondi de cet opérande à « sup ».
            ['ASSIETTE_CALC', 'Assiette imposable annuelle', 'calcul', 'IMPOT', $calc([['+', 'BASE_ANNUELLE'], ['-', 'FRAIS_PRO'], ['-', 'DEDUCTIONS']])],
            ['ASSIETTE_IRPP', 'Assiette annuelle de l’IRPP', 'test', 'IMPOT', $si('ASSIETTE_CALC', '<', '0', '0', 'ASSIETTE_CALC')],

            // Barèmes (versionnés : une nouvelle loi de finances = une nouvelle version datée)
            // Barème 2018-2024 (paie-tunisie.com ; Kompta : IRPP_ANNUEL, 01/01/2018 → 31/12/2024)
            ['IRPP_ANNUEL', 'Barème IRPP annuel (2018-2024)', 'tranche', 'TRANCHE', ['base' => 'ASSIETTE_IRPP', 'mode' => 'progressif', 'lignes' => [
                ['de' => '0', 'a' => '5000', 'taux' => '0'],
                ['de' => '5000', 'a' => '20000', 'taux' => '26'],
                ['de' => '20000', 'a' => '30000', 'taux' => '28'],
                ['de' => '30000', 'a' => '50000', 'taux' => '32'],
                ['de' => '50000', 'a' => null, 'taux' => '35'],
            ]], '2018-01-01', '2024-12-31'],
            ['IRPP_ANNUEL', 'Barème IRPP annuel (LF 2025)', 'tranche', 'TRANCHE', ['base' => 'ASSIETTE_IRPP', 'mode' => 'progressif', 'lignes' => [
                ['de' => '0', 'a' => '5000', 'taux' => '0'],
                ['de' => '5000', 'a' => '10000', 'taux' => '15'],
                ['de' => '10000', 'a' => '20000', 'taux' => '25'],
                ['de' => '20000', 'a' => '30000', 'taux' => '30'],
                ['de' => '30000', 'a' => '40000', 'taux' => '33'],
                ['de' => '40000', 'a' => '50000', 'taux' => '36'],
                ['de' => '50000', 'a' => '70000', 'taux' => '38'],
                ['de' => '70000', 'a' => null, 'taux' => '40'],
            ]], '2025-01-01'],
            // CSS (paramétrage Kompta, TEST_CSS) : si l'assiette annuelle dépasse 5 000 DT, taux appliqué
            // à TOUTE l'assiette — 0,5 % depuis le 01/01/2023, 1 % de 2018 à 2022.
            ['TAUX_CSS', 'Taux de la CSS (%)', 'constante', 'IMPOT', ['valeur' => '1'], '2018-01-01', '2022-12-31'],
            ['TAUX_CSS', 'Taux de la CSS (%)', 'constante', 'IMPOT', ['valeur' => '0.5'], '2023-01-01'],
            ['SEUIL_CSS', 'Seuil d’assiette de la CSS', 'constante', 'IMPOT', ['valeur' => '5000']],
            ['CSS_CALC', 'CSS sur l’assiette annuelle', 'calcul', 'IMPOT', $calc([['+', 'ASSIETTE_IRPP'], ['*', 'TAUX_CSS'], ['/', '100']], null)],
            ['CSS_ANNUEL', 'Contribution sociale de solidarité annuelle', 'test', 'IMPOT', $si('ASSIETTE_IRPP', '>', 'SEUIL_CSS', 'CSS_CALC', '0')],

            // IRPP et CSS du mois, selon le mode
            ['IRPP_MENS', 'IRPP du mois — mode mensuel', 'calcul', 'IMPOT', $calc([['+', 'IRPP_ANNUEL'], ['/', 'MOIS_REF']])],
            ['IRPP_AJ', 'IRPP du mois — mode ajusté', 'calcul', 'IMPOT', $calc([['+', 'IRPP_ANNUEL'], ['-', 'CUMUL_IRPP_ANT'], ['/', 'MOIS_RESTANTS']])],
            ['IRPP_MOIS', 'IRPP du mois', 'test', 'IMPOT', $si('MODE_AJUSTE', '=', '1', 'IRPP_AJ', 'IRPP_MENS')],
            ['CSS_MENS', 'CSS du mois — mode mensuel', 'calcul', 'IMPOT', $calc([['+', 'CSS_ANNUEL'], ['/', 'MOIS_REF']])],
            ['CSS_AJ', 'CSS du mois — mode ajusté', 'calcul', 'IMPOT', $calc([['+', 'CSS_ANNUEL'], ['-', 'CUMUL_CSS_ANT'], ['/', 'MOIS_RESTANTS']])],
            ['CSS_MOIS', 'CSS du mois', 'test', 'IMPOT', $si('MODE_AJUSTE', '=', '1', 'CSS_AJ', 'CSS_MENS')],
        ];
    }

    /**
     * Rubriques : [code, libellé, ordre, type, mémo, sens, formule, nombre, base, taux, [brut, cot_sal, cot_pat, imposable, net], modèles].
     * Modèles : M = mensuel (STANDARD), H = horaire (HORAIRE).
     *
     * @return list<array{0: string, 1: string, 2: int, 3: string, 4: ?string, 5: string, 6: string, 7: ?string, 8: ?string, 9: ?string, 10: array{int, int, int, int, int}, 11: string}>
     */
    public static function rubriques(): array
    {
        $gainSoumis = [1, 0, 0, 1, 1];

        return [
            ['SAL_BASE', 'Salaire de base', 10, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'SALAIRE_BASE', null, $gainSoumis, 'M'],
            ['SAL_HORAIRE', 'Salaire horaire', 11, 'brut', 'BRUT', 'gain', 'NB', 'HEURES_TRAV', 'TAUX_HORAIRE', null, $gainSoumis, 'H'],
            ['HS_125', 'Heures supplémentaires 125 %', 20, 'brut', 'BRUT', 'gain', 'NBT', 'HS_125', 'TAUX_HORAIRE_EFF', 'TAUX_HS_125', $gainSoumis, 'M'],
            ['HS_175', 'Heures supplémentaires 175 %', 21, 'brut', 'BRUT', 'gain', 'NBT', 'HS_175', 'TAUX_HORAIRE_EFF', 'TAUX_HS_175', $gainSoumis, 'M'],
            ['ABSENCE', 'Retenue pour absence', 30, 'brut', 'BRUT', 'retenue', 'NB', 'JOURS_ABSENCE', 'SALAIRE_JOUR', null, [-1, 0, 0, -1, -1], 'M'],
            ['PRIME_PRES', 'Prime de présence', 40, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_PRESENCE', null, $gainSoumis, 'MH'],
            ['PRIME_REND', 'Prime de rendement', 50, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_RENDEMENT', null, $gainSoumis, 'MH'],
            // Rubriques reprises du paramétrage Kompta (montants saisis sur le bulletin)
            ['PRIME_TRSP', 'Prime de transport', 51, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_TRANSPORT', null, $gainSoumis, 'MH'],
            ['PRIME_RESP', 'Prime de responsabilité', 52, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_RESPONSABILITE', null, $gainSoumis, 'MH'],
            ['PRIME_PEDA', 'Prime pédagogique', 53, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_PEDAGOGIQUE', null, $gainSoumis, 'MH'],
            ['PRIME_PROD', 'Prime de productivité', 54, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_PRODUCTIVITE', null, $gainSoumis, 'MH'],
            ['PRIME_SPEC', 'Prime spécifique', 55, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_SPECIFIQUE', null, $gainSoumis, 'MH'],
            ['PRIME_13', 'Prime de 13e mois', 56, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'PRIME_13_MOIS', null, $gainSoumis, 'MH'],
            ['RAPPEL', 'Rappel', 57, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'RAPPEL', null, $gainSoumis, 'MH'],
            ['CONGE_PAYE', 'Congé payé', 60, 'brut', 'BRUT', 'gain', 'NB', 'JOURS_CONGE', 'SALAIRE_JOUR', null, $gainSoumis, 'MH'],
            ['HEURES_NUIT', 'Heures de nuit', 61, 'brut', 'BRUT', 'gain', 'NB', 'HEURES_NUIT', 'TAUX_HORAIRE_EFF', null, $gainSoumis, 'MH'],
            ['JOUR_FERIE', 'Jour férié', 62, 'brut', 'BRUT', 'gain', 'NB', 'JOURS_FERIES', 'SALAIRE_JOUR', null, $gainSoumis, 'MH'],
            ['JOUR_FERIE_TRAV', 'Jour férié travaillé', 63, 'brut', 'BRUT', 'gain', 'NBT', 'JOURS_FERIES_TRAV', 'SALAIRE_JOUR', 'TAUX_FERIE_TRAV', $gainSoumis, 'MH'],
            ['STC', 'Solde de tout compte', 70, 'brut', 'BRUT', 'gain', 'MONTANT', null, 'STC', null, $gainSoumis, 'MH'],
            ['TOT_BRUT', 'Salaire brut', 90, 'sous_total', null, 'info', 'MONTANT', null, 'BRUT', null, [0, 0, 0, 0, 0], 'MH'],
            ['CNSS', 'Cotisation CNSS', 100, 'cotisation', 'COTISATION', 'retenue', 'BT', null, 'BRUT', 'CNSS_SAL', [0, 1, 0, -1, -1], 'MH'],
            ['TOT_IMPOSABLE', 'Salaire imposable', 105, 'sous_total', null, 'info', 'MONTANT', null, 'IMPOSABLE', null, [0, 0, 0, 0, 0], 'MH'],
            ['IRPP', 'Retenue IRPP', 110, 'impot', 'IMPOT', 'retenue', 'MONTANT', null, 'IRPP_MOIS', null, [0, 0, 0, 0, -1], 'MH'],
            ['CSS', 'Contribution sociale de solidarité', 120, 'impot', 'IMPOT', 'retenue', 'MONTANT', null, 'CSS_MOIS', null, [0, 0, 0, 0, -1], 'MH'],
            ['IND_TRANSPORT', 'Indemnité de transport', 130, 'non_soumis', null, 'gain', 'MONTANT', null, 'IND_TRANSPORT', null, [0, 0, 0, 0, 1], 'MH'],
            ['AVANCE', 'Avance sur salaire', 140, 'non_soumis', null, 'retenue', 'MONTANT', null, 'AVANCE', null, [0, 0, 0, 0, -1], 'MH'],
            ['PRET', 'Remboursement de prêt', 145, 'non_soumis', null, 'retenue', 'MONTANT', null, 'REMB_PRET', null, [0, 0, 0, 0, -1], 'MH'],
            ['TOT_NET', 'Net à payer', 150, 'sous_total', null, 'info', 'MONTANT', null, 'NET', null, [0, 0, 0, 0, 0], 'MH'],
            ['CNSS_PAT', 'CNSS part patronale', 200, 'cotisation', 'COTISATION', 'patronal', 'BT', null, 'BRUT', 'CNSS_PAT', [0, 0, 1, 0, 0], 'MH'],
            ['ACC_TRAV', 'Accident de travail', 210, 'cotisation', 'COTISATION', 'patronal', 'BT', null, 'BRUT', 'TAUX_AT', [0, 0, 1, 0, 0], 'MH'],
            ['TFP', 'Taxe de formation professionnelle', 220, 'cotisation', 'COTISATION', 'patronal', 'BT', null, 'BRUT', 'TAUX_TFP', [0, 0, 1, 0, 0], 'MH'],
            ['FOPROLOS', 'FOPROLOS', 230, 'cotisation', 'COTISATION', 'patronal', 'BT', null, 'BRUT', 'FOPROLOS_PAT', [0, 0, 1, 0, 0], 'MH'],
        ];
    }
}
