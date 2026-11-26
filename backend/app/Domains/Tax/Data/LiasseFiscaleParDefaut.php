<?php

namespace App\Domains\Tax\Data;

/**
 * Lignes de la liasse fiscale copiées dans chaque dossier.
 *
 * Codes (F6001… à F6005…), libellés, types (RUBRIQUE, COMPTE, SAISIE_MANUELLE, FORMULE…) et
 * rattachements repris de la structure de Kompta : bilan actif (brut, amortissements, net),
 * passif, état de résultat, état des flux (modèle autorisé) et détermination du résultat fiscal.
 *
 * ⚠ À FAIRE VÉRIFIER PAR UN EXPERT-COMPTABLE (docs/SEEDS_A_VERIFIER.md, § 9b) : les plages de
 *   comptes et les formules sont une proposition sur le plan SCE par défaut ; elles restent
 *   modifiables ligne par ligne dans chaque dossier.
 *
 * Calcul : solde | mouvement | variation (plages de comptes, sens debit = D − C, credit = C − D),
 *          total | total_positif | total_negatif (formule ; « * » = somme des lignes filles),
 *          tresorerie_debut | tresorerie_fin, saisie.
 */
final class LiasseFiscaleParDefaut
{
    public const COMPTES_TRESORERIE = '53, 54, 58';

    public const FORMULAIRES = [
        'actif' => 'Actif — Bilan',
        'passif' => 'Passif',
        'resultat' => 'Résultat',
        'flux' => 'État des flux de trésorerie',
        'fiscal' => 'Résultat fiscal',
    ];

    private const TYPES = ['R' => 'RUBRIQUE', 'C' => 'COMPTE', 'S' => 'SAISIE_MANUELLE', 'CS' => 'COMPTE_SAISIE', 'F' => 'FORMULE', 'FS' => 'FORMULE_SAISIE'];

    /** @return list<array<string, mixed>> */
    public static function lignes(): array
    {
        $sortie = [];
        foreach ([
            'actif' => self::actif(), 'passif' => self::passif(), 'resultat' => self::resultat(),
            'flux' => self::flux(), 'fiscal' => self::fiscal(),
        ] as $formulaire => $lignes) {
            // « * » : somme des lignes filles
            foreach ($lignes as $i => $l) {
                if ($l[7] === '*') {
                    $enfants = array_values(array_map(fn ($e) => $e[0], array_filter($lignes, fn ($e) => $e[4] === $l[0])));
                    $lignes[$i][7] = $enfants === [] ? null : implode('+', $enfants);
                }
            }
            foreach ($lignes as $i => [$code, $libelle, $type, $niveau, $parent, $calcul, $sens, $def]) {
                $estFormule = str_starts_with($calcul, 'total');
                $sortie[] = [
                    'formulaire' => $formulaire, 'ordre' => $i + 1, 'code' => $code, 'libelle' => $libelle,
                    'type' => self::TYPES[$type], 'niveau' => $niveau, 'parent_code' => $parent,
                    'calcul' => $estFormule && $def === null ? 'saisie' : $calcul, 'sens' => $sens,
                    'plages' => $estFormule ? null : $def, 'formule' => $estFormule ? $def : null,
                ];
            }
        }

        return $sortie;
    }

    /**
     * Bilan actif : 68 postes déclinés en brut (F60010…), amortissements / provisions (F60011…) et net (F60012…).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: string, 6: string, 7: ?string}>
     */
    private static function actif(): array
    {
        // [n°, libellé, type, parent, plages brut, plages amortissements]
        $postes = [
            [1, 'Actifs non courants', 'R', null, '0002+0031', '0002+0031'],
            [2, 'Actifs immobilisés', 'R', null, '0003+0012+0021', '0003+0012+0021'],
            [3, 'Immobilisations incorporelles', 'R', null, '*', '*'],
            [4, 'Investissement recherche et développement', 'C', 3, '211', '2811'],
            [5, 'Concessions de marques, brevets, licences, marques', 'C', 3, '212', '2812'],
            [6, 'Logiciels', 'C', 3, '213', '2813'],
            [7, 'Fonds commercial', 'C', 3, '214', '2814'],
            [8, 'Droit au bail', 'C', 3, '215', '2815'],
            [9, 'Autres immobilisations incorporelles', 'C', 3, '216:219', '2816:2819, 291'],
            [10, 'Immobilisations incorporelles en cours', 'C', 3, '231', '2931'],
            [11, 'Avances et acomptes versés sur commandes d’immobilisations incorporelles', 'C', 3, '237', null],
            [12, 'Immobilisations corporelles', 'R', null, '*', '*'],
            [13, 'Terrains', 'C', 12, '221', '2821, 2921'],
            [14, 'Constructions', 'C', 12, '222', '2822'],
            [15, 'Installations techniques, matériel et outillage industriels', 'C', 12, '223', '2823'],
            [16, 'Matériel de transport', 'C', 12, '224', '2824'],
            [17, 'Autres immobilisations corporelles', 'C', 12, '225:229', '2825:2829'],
            [18, 'Immobilisations corporelles en cours', 'C', 12, '232', '2932'],
            [19, 'Avances et acomptes versés sur commandes d’immobilisations corporelles', 'C', 12, '238', null],
            [20, 'Immobilisations à statut juridique particulier', 'C', 12, '24', '284'],
            [21, 'Immobilisations financières', 'R', null, '*', '*'],
            [22, 'Actions', 'C', 21, '251', '295'],
            [23, 'Autres créances rattachées à des participations', 'C', 21, '252:254', null],
            [24, 'Créances rattachées à des sociétés en participation', 'C', 21, '255:258', null],
            [25, 'Versements à effectuer sur titres de participation non libérés', 'C', 21, '259', null],
            [26, 'Titres immobilisés (droit de propriété)', 'C', 21, '261:262', '296:297'],
            [27, 'Titres immobilisés (droit de créance)', 'C', 21, '263:268', null],
            [28, 'Dépôts et cautionnements versés', 'C', 21, '275', null],
            [29, 'Autres créances immobilisées', 'C', 21, '27, -275, -279', null],
            [30, 'Versements à effectuer sur titres immobilisés non libérés', 'C', 21, '269, 279', null],
            [31, 'Autres actifs non courants', 'R', null, '*', '*'],
            [32, 'Frais préliminaires', 'C', 31, '201', null],
            [33, 'Charges à répartir', 'C', 31, '202', null],
            [34, 'Frais d’émission et primes de remboursement des emprunts', 'C', 31, '203:209', null],
            [35, 'Écarts de conversion', 'C', 31, '476(D)', null],
            [36, 'Actifs courants', 'R', null, '0037+0044+0050+0059+0064', '0037+0044+0050+0059+0064'],
            [37, 'Stocks', 'R', null, '*', '*'],
            [38, 'Stocks de matières premières et fournitures liées', 'C', 37, '31', '39, -392:397'],
            [39, 'Stocks des autres approvisionnements', 'C', 37, '32', '392'],
            [40, 'Stocks d’en-cours de production de biens', 'C', 37, '33', '393'],
            [41, 'Stocks d’en-cours de production de services', 'C', 37, '34', '394'],
            [42, 'Stocks de produits', 'C', 37, '35:36', '395:396'],
            [43, 'Stocks de marchandises', 'C', 37, '37:38', '397'],
            [44, 'Clients et comptes rattachés', 'R', null, '*', '*'],
            [45, 'Clients et comptes rattachés', 'C', 44, '411:412(D), 414:415(D), 419(D)', '491'],
            [46, 'Clients — effets à recevoir', 'C', 44, '413(D)', null],
            [47, 'Clients douteux ou litigieux', 'C', 44, '416(D)', null],
            [48, 'Créances sur travaux non encore facturables', 'C', 44, '417(D)', null],
            [49, 'Clients — produits non encore facturés (produits à recevoir)', 'C', 44, '418(D)', null],
            [50, 'Autres actifs courants', 'R', null, '*', '*'],
            [51, 'Fournisseurs débiteurs', 'C', 50, '40(D)', null],
            [52, 'Personnel et comptes rattachés', 'C', 50, '42(D)', null],
            [53, 'État et collectivités publiques', 'C', 50, '43(D), 44(D)', null],
            [54, 'Sociétés du groupe et associés', 'C', 50, '45(D)', null],
            [55, 'Débiteurs divers et créditeurs divers', 'C', 50, '46(D)', '49, -491'],
            [56, 'Comptes transitoires ou d’attente', 'C', 50, '47(D), -476(D)', null],
            [57, 'Comptes de régularisation', 'C', 50, '48(D)', null],
            [58, 'Provisions / dépréciation des comptes débiteurs divers', 'S', 50, null, null],
            [59, 'Placements et autres actifs financiers', 'R', null, '*', '*'],
            [60, 'Prêts et autres créances financières courants', 'C', 59, '50(D), 51(D)', '591'],
            [61, 'Placements courants', 'C', 59, '52(D)', '59, -591'],
            [62, 'Régies d’avances et accréditifs', 'C', 59, '55(D)', null],
            [63, 'Provisions / dépréciation des comptes financiers', 'S', 59, null, null],
            [64, 'Liquidités et équivalents de liquidités', 'R', null, '*', '*'],
            [65, 'Banques, établissements financiers et assimilés', 'C', 64, '53(D), 58(D)', null],
            [66, 'Caisse', 'C', 64, '54(D)', null],
            [67, 'Autres postes des actifs du bilan', 'S', 64, null, null],
            [68, 'Total des actifs', 'R', null, '0001+0036', '0001+0036'],
        ];

        $c = fn (int $serie, int|string $n) => sprintf('F6001%d%03d', $serie, (int) $n);
        $formule = fn (int $serie, ?string $def) => $def === null || $def === '*' ? $def
            : (string) preg_replace_callback('/\d{4}/', fn ($m) => $c($serie, $m[0]), $def);

        $lignes = [];
        foreach ([[0, 'Brut', 'debit'], [1, 'Amortissement/Provision', 'credit']] as [$serie, $suffixe, $sens]) {
            foreach ($postes as [$n, $libelle, $type, $parent, $brut, $amort]) {
                $def = $serie === 0 ? $brut : $amort;
                $lignes[] = [
                    $c($serie, $n), "{$libelle} ({$suffixe})", $type, $parent === null ? 0 : 1, $parent === null ? null : $c($serie, $parent),
                    match ($type) {
                        'R' => 'total', 'S' => 'saisie', default => 'solde'
                    }, $sens,
                    $type === 'R' ? $formule($serie, $def) : $def,
                ];
            }
        }
        foreach ($postes as [$n, $libelle]) {
            $lignes[] = [$c(2, $n), "{$libelle} (Net)", 'R', 0, null, 'total', 'debit', $c(0, $n).'-'.$c(1, $n)];
        }

        return $lignes;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: string, 6: string, 7: ?string}> */
    private static function passif(): array
    {
        $c = fn (int $n) => sprintf('F6002%04d', $n);
        $l = fn (int $n, string $libelle, string $type, ?int $parent, ?string $def) => [
            $c($n), "{$libelle} (Net Exercice)", $type, $parent === null ? 0 : 1, $parent === null ? null : $c($parent),
            match ($type) {
                'R' => 'total', 'S' => 'saisie', default => 'solde'
            }, 'credit',
            $type === 'R' && $def !== '*' && $def !== null ? (string) preg_replace_callback('/\b\d{4}\b/', fn ($m) => $c((int) $m[0]), $def) : $def,
        ];

        return [
            $l(1, 'Capitaux propres', 'R', null, '*'),
            $l(2, 'Capital social', 'C', 1, '10'),
            $l(3, 'Réserves', 'C', 1, '11'),
            $l(4, 'Autres capitaux propres', 'C', 1, '14'),
            $l(5, 'Résultats reportés', 'C', 1, '12'),
            $l(6, 'Capitaux propres avant résultat de l’exercice', 'R', null, '0001'),
            $l(7, 'Résultat de l’exercice', 'C', 6, '13, 6:7'),
            $l(8, 'Total Passifs', 'R', null, '0006+0007'),
            $l(9, 'Passifs non courants', 'R', null, '0010+0019+0022'),
            $l(10, 'Emprunts', 'R', null, '*'),
            $l(11, 'Emprunts obligataires (assortis de sûretés)', 'C', 10, '161'),
            $l(12, 'Emprunts auprès d’établissements financiers (assortis de sûretés)', 'C', 10, '162'),
            $l(13, 'Emprunts auprès d’établissements financiers (assortis de sûretés)', 'C', 10, '163'),
            $l(14, 'Emprunts et dettes assorties de conditions particulières', 'C', 10, '164'),
            $l(15, 'Emprunts non assortis de sûretés', 'C', 10, '166:167'),
            $l(16, 'Dettes rattachées à des participations', 'C', 10, '17'),
            $l(17, 'Dépôts et cautionnements reçus', 'C', 10, '165'),
            $l(18, 'Autres emprunts et dettes', 'C', 10, '160, 168:169'),
            $l(19, 'Autres passifs financiers', 'R', null, '*'),
            $l(20, 'Écarts de conversion', 'C', 19, '477(C)'),
            $l(21, 'Autres passifs financiers', 'C', 19, '18'),
            $l(22, 'Provisions', 'R', null, '*'),
            $l(23, 'Provisions pour risques', 'C', 22, '150:151, 159'),
            $l(24, 'Provisions pour charges à répartir sur plusieurs exercices', 'C', 22, '152'),
            $l(25, 'Provisions pour retraites et obligations similaires', 'C', 22, '153'),
            $l(26, 'Provisions d’origine réglementaire', 'C', 22, '154'),
            $l(27, 'Provisions pour impôts', 'C', 22, '155'),
            $l(28, 'Provisions pour renouvellement des immobilisations', 'C', 22, '156'),
            $l(29, 'Provisions pour amortissement', 'C', 22, '157'),
            $l(30, 'Autres provisions pour charges', 'C', 22, '158'),
            $l(31, 'Passifs courants', 'R', null, '0032+0038+0047'),
            $l(32, 'Fournisseurs et comptes rattachés', 'R', null, '*'),
            $l(33, 'Fournisseurs d’exploitation', 'C', 32, '400:402(C), 406:407(C), 409(C)'),
            $l(34, 'Fournisseurs d’exploitation — effets à payer', 'C', 32, '403(C)'),
            $l(35, 'Fournisseurs d’immobilisations', 'C', 32, '404(C)'),
            $l(36, 'Fournisseurs d’immobilisations — effets à payer', 'C', 32, '405(C)'),
            $l(37, 'Fournisseurs — factures non parvenues', 'C', 32, '408(C)'),
            $l(38, 'Autres passifs courants', 'R', null, '*'),
            $l(39, 'Clients créditeurs', 'C', 38, '41(C)'),
            $l(40, 'Sociétés du groupe et associés', 'C', 38, '42(C)'),
            $l(41, 'État et collectivités publiques', 'C', 38, '43(C), 44(C)'),
            $l(42, 'Sociétés du groupe et associés', 'C', 38, '45(C)'),
            $l(43, 'Débiteurs divers et créditeurs divers', 'C', 38, '46(C)'),
            $l(44, 'Comptes transitoires ou d’attente', 'C', 38, '47(C), -477(C)'),
            $l(45, 'Comptes de régularisation', 'C', 38, '48(C)'),
            $l(46, 'Provisions courantes pour risques et charges', 'C', 38, null),
            $l(47, 'Concours bancaires et autres passifs financiers', 'R', null, '*'),
            $l(48, 'Emprunts et autres dettes financières courants', 'C', 47, '50(C)'),
            $l(49, 'Emprunts échus et impayés', 'C', 47, null),
            $l(50, 'Intérêts courus', 'C', 47, null),
            $l(51, 'Banques, établissements financiers et assimilés', 'C', 47, '51(C), 52(C), 53(C), 54(C), 55(C), 58(C)'),
            $l(52, 'Autres postes des capitaux propres et passifs du bilan', 'C', 47, null),
            $l(53, 'Total des capitaux propres et passifs', 'R', null, '0008+0009+0031'),
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: string, 6: string, 7: ?string}> */
    private static function resultat(): array
    {
        $c = fn (int $n) => sprintf('F6003%04d', $n);
        // sens : « credit » pour les produits, « debit » pour les charges (chaque ligne est présentée positive)
        $l = fn (int $n, string $libelle, string $type, ?int $parent, string $sens, ?string $def) => [
            $c($n), "{$libelle} (Net Exercice)", $type, $parent === null ? 0 : 1, $parent === null ? null : $c($parent),
            match ($type) {
                'R' => 'total', 'S' => 'saisie', default => 'mouvement'
            }, $sens,
            $type === 'R' && $def !== '*' && $def !== null ? (string) preg_replace_callback('/\b\d{4}\b/', fn ($m) => $c((int) $m[0]), $def) : $def,
        ];
        $p = 'credit';
        $ch = 'debit';

        return [
            $l(1, 'Produits d’exploitation', 'R', null, $p, '0002+0015'),
            $l(2, 'Revenus', 'R', null, $p, '0003+0006'),
            $l(3, 'Ventes nettes des marchandises', 'R', null, $p, '*'),
            $l(4, 'Ventes de marchandises', 'C', 3, $p, '707'),
            $l(5, 'Rabais, remises et ristournes accordés sur ventes de marchandises', 'C', 3, $p, '7097'),
            $l(6, 'Ventes nettes de la production', 'R', null, $p, '*'),
            $l(7, 'Ventes de produits finis', 'C', 6, $p, '701'),
            $l(8, 'Ventes de produits intermédiaires', 'C', 6, $p, '702'),
            $l(9, 'Ventes de produits résiduels', 'C', 6, $p, '703'),
            $l(10, 'Ventes des travaux', 'C', 6, $p, '704'),
            $l(11, 'Ventes des études et prestations de services', 'C', 6, $p, '705:706'),
            $l(12, 'Produits des activités annexes', 'C', 6, $p, '708'),
            $l(13, 'Rabais, remises et ristournes accordés sur ventes de la production', 'C', 6, $p, '709, -7097'),
            $l(14, 'Production immobilisée', 'C', 6, $p, '72'),
            $l(15, 'Autres produits d’exploitation', 'R', null, $p, '*'),
            $l(16, 'Produits divers ordinaires (sans gains sur cession d’immobilisations)', 'C', 15, $p, '73, -732'),
            $l(17, 'Subventions d’exploitation et d’équilibre', 'C', 15, $p, '74'),
            $l(18, 'Reprises sur amortissements et provisions', 'C', 15, $p, '78'),
            $l(19, 'Transferts de charges', 'C', 15, $p, '79'),
            $l(20, 'Charges d’exploitation', 'R', null, $ch, '0021+0025+0029+0036+0046+0053'),
            $l(21, 'Variation des stocks de produits finis et des en-cours', 'R', null, $ch, '*'),
            $l(22, 'Variation des en-cours de production de biens', 'C', 21, $ch, '7133'),
            $l(23, 'Variation des en-cours de production de services', 'C', 21, $ch, '7134'),
            $l(24, 'Variation des stocks de produits', 'C', 21, $ch, '71, -7133, -7134'),
            $l(25, 'Achats de marchandises consommés', 'R', null, $ch, '*'),
            $l(26, 'Achats de marchandises', 'C', 25, $ch, '607'),
            $l(27, 'Rabais, remises et ristournes obtenus sur achats de marchandises', 'C', 25, $ch, '6097'),
            $l(28, 'Variation des stocks de marchandises', 'C', 25, $ch, '6037'),
            $l(29, 'Achats d’approvisionnements consommés', 'R', null, $ch, '*'),
            $l(30, 'Achats stockés — matières premières et fournitures liées', 'C', 29, $ch, '601'),
            $l(31, 'Achats stockés — autres approvisionnements', 'C', 29, $ch, '602, 608'),
            $l(32, 'Rabais, remises et ristournes obtenus sur achats de matières premières et fournitures liées', 'C', 29, $ch, '609, -6092, -6097'),
            $l(33, 'Rabais, remises et ristournes obtenus sur achats d’autres approvisionnements', 'C', 29, $ch, '6092'),
            $l(34, 'Variation des stocks de matières premières et fournitures', 'C', 29, $ch, '6031'),
            $l(35, 'Variation des stocks des autres approvisionnements', 'C', 29, $ch, '603, -6031, -6037'),
            $l(36, 'Charges de personnel', 'R', null, $ch, '*'),
            $l(37, 'Salaires et compléments de salaires', 'C', 36, $ch, '640'),
            $l(38, 'Appointements et compléments d’appointements', 'C', 36, $ch, '641'),
            $l(39, 'Indemnités représentatives de frais', 'C', 36, $ch, '642'),
            $l(40, 'Commissions au personnel', 'C', 36, $ch, '643'),
            $l(41, 'Rémunérations des administrateurs, gérants et associés', 'C', 36, $ch, '644'),
            $l(42, 'Charges connexes aux salaires, appointements, commissions et rémunérations', 'C', 36, $ch, '645'),
            $l(43, 'Charges sociales légales', 'C', 36, $ch, '647'),
            $l(44, 'Charges de personnel sur modifications comptables à imputer au résultat de l’exercice ou activité abandonnée', 'C', 36, $ch, null),
            $l(45, 'Autres charges de personnel et autres charges sociales', 'C', 36, $ch, '646, 648:649'),
            $l(46, 'Dotations aux amortissements et aux provisions', 'R', null, $ch, '*'),
            $l(47, 'Dotations aux amortissements et aux provisions — charges ordinaires (autres que financières)', 'C', 46, $ch, '68, -685:686'),
            $l(48, 'Dotations aux résorptions des charges reportées', 'C', 46, $ch, null),
            $l(49, 'Dotations aux provisions pour risques et charges d’exploitation', 'C', 46, $ch, null),
            $l(50, 'Dotations aux provisions pour dépréciation des immobilisations incorporelles et corporelles', 'C', 46, $ch, null),
            $l(51, 'Dotations aux provisions pour dépréciation des actifs courants', 'C', 46, $ch, null),
            $l(52, 'Dotations aux amortissements et provisions sur modifications comptables', 'C', 46, $ch, null),
            $l(53, 'Autres charges d’exploitation', 'R', null, $ch, '*'),
            $l(54, 'Achats d’études et prestations de services (y compris sous-traitance de production)', 'C', 53, $ch, '604'),
            $l(55, 'Achats de matériel, équipements et travaux', 'C', 53, $ch, '605'),
            $l(56, 'Achats non stockés non rattachés', 'C', 53, $ch, '606'),
            $l(57, 'Services extérieurs', 'C', 53, $ch, '61'),
            $l(58, 'Autres services extérieurs', 'C', 53, $ch, '62'),
            $l(59, 'Charges diverses ordinaires', 'C', 53, $ch, '63, -632'),
            $l(60, 'Impôts, taxes et versements assimilés', 'C', 53, $ch, '66'),
            $l(61, 'Résultat d’exploitation', 'R', null, $p, '0001-0020'),
            $l(62, 'Charges financières nettes', 'R', null, $ch, '*'),
            $l(63, 'Charges financières', 'C', 62, $ch, '65'),
            $l(64, 'Dotations aux amortissements et provisions — charges financières', 'C', 62, $ch, '685:686'),
            $l(65, 'Produits des placements', 'R', null, $p, '*'),
            $l(66, 'Produits financiers', 'C', 65, $p, '75:76'),
            $l(67, 'Reprises sur provisions (à inscrire dans les produits financiers)', 'C', 65, $p, null),
            $l(68, 'Transferts de charges financières', 'C', 65, $p, null),
            $l(69, 'Autres gains ordinaires', 'R', null, $p, '*'),
            $l(70, 'Produits nets sur cessions d’immobilisations', 'C', 69, $p, '732'),
            $l(71, 'Autres gains sur éléments non récurrents ou exceptionnels', 'C', 69, $p, null),
            $l(72, 'Autres pertes ordinaires', 'R', null, $ch, '*'),
            $l(73, 'Charges nettes sur cession d’immobilisations', 'C', 72, $ch, '632'),
            $l(74, 'Autres pertes sur éléments non récurrents ou exceptionnels', 'C', 72, $ch, null),
            $l(75, 'Réduction de valeur', 'C', 72, $ch, null),
            $l(76, 'Résultat des activités ordinaires avant impôt', 'R', null, $p, '0061-0062+0065+0069-0072'),
            $l(77, 'Impôt sur les bénéfices', 'R', null, $ch, '*'),
            $l(78, 'Impôts sur les bénéfices calculés sur le résultat des activités ordinaires', 'C', 77, $ch, '69'),
            $l(79, 'Autres impôts sur le bénéfice (régimes particuliers)', 'C', 77, $ch, null),
            $l(80, 'Résultat des activités ordinaires après impôt', 'R', null, $p, '0076-0077'),
            $l(81, 'Éléments extraordinaires (gains / pertes)', 'R', null, $p, '0082-0083'),
            $l(82, 'Gains extraordinaires', 'C', 81, $p, '77'),
            $l(83, 'Pertes extraordinaires', 'C', 81, $ch, '67'),
            $l(84, 'Résultat net de l’exercice', 'R', null, $p, '0080+0081'),
            $l(85, 'Effets des modifications comptables (net d’impôt)', 'R', null, $p, '0086-0087+0088'),
            $l(86, 'Effet positif des modifications comptables affectant les résultats reportés', 'C', 85, $p, null),
            $l(87, 'Effet négatif des modifications comptables affectant les résultats reportés', 'C', 85, $ch, null),
            $l(88, 'Autres postes des comptes de résultat', 'S', 85, $p, null),
            $l(89, 'Résultat après modifications comptables', 'R', null, $p, '0084+0085'),
        ];
    }

    /**
     * État des flux de trésorerie — modèle autorisé (méthode indirecte). Les variations couvrent
     * chaque compte de bilan hors trésorerie une seule fois : variation de trésorerie = clôture − ouverture.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: string, 6: string, 7: ?string}>
     */
    private static function flux(): array
    {
        $c = fn (int $n) => sprintf('F6004%04d', $n);
        $l = fn (int $n, string $libelle, string $type, ?int $parent, string $calcul, ?string $def, string $sens = 'credit') => [
            $c($n), $libelle, $type, $parent === null ? 0 : 1, $parent === null ? null : $c($parent), $calcul, $sens,
            str_starts_with($calcul, 'total') && $def !== '*' && $def !== null ? (string) preg_replace_callback('/\b\d{4}\b/', fn ($m) => $c((int) $m[0]), $def) : $def,
        ];

        return [
            $l(1, 'Flux de trésorerie provenant de (affectés à) l’exploitation', 'R', null, 'total', '0002+0003+0004+0005+0006+0007+0008+0009+0010'),
            $l(2, 'Résultat net', 'R', null, 'mouvement', '6:7'),
            $l(3, 'Ajustement amortissements et provisions', 'R', null, 'variation', '15, 28:29, 39, 49, 59'),
            $l(4, 'Variation des stocks', 'R', null, 'variation', '31:38'),
            $l(5, 'Variation des créances', 'R', null, 'variation', '41'),
            $l(6, 'Variation des autres actifs', 'R', null, 'variation', '42:48'),
            $l(7, 'Variation des fournisseurs et autres dettes', 'R', null, 'variation', '40'),
            $l(8, 'Ajustement plus ou moins-values de cession', 'R', null, 'saisie', null),
            $l(9, 'Ajustement transferts de charges', 'R', null, 'saisie', null),
            $l(10, 'Autres (flux de trésorerie provenant de l’exploitation)', 'S', 9, 'saisie', null),
            $l(11, 'Flux de trésorerie provenant des (affectés aux) activités d’investissement', 'R', null, 'total', '*'),
            $l(12, 'Décaissements provenant de l’acquisition d’immobilisations corporelles et incorporelles', 'S', 11, 'variation', '20:24'),
            $l(13, 'Encaissements provenant de la cession d’immobilisations corporelles et incorporelles', 'S', 11, 'saisie', null),
            $l(14, 'Décaissements provenant de l’acquisition d’immobilisations financières', 'S', 11, 'variation', '25:27'),
            $l(15, 'Encaissements provenant de la cession d’immobilisations financières', 'S', 11, 'saisie', null),
            $l(16, 'Autres (flux de trésorerie des activités d’investissement)', 'S', 11, 'variation', '51:52, 55'),
            $l(17, 'Flux de trésorerie provenant des (affectés aux) activités de financement', 'R', null, 'total', '*'),
            $l(18, 'Encaissements suite à l’émission d’actions', 'S', 17, 'variation', '10, 14'),
            $l(19, 'Dividendes et autres distributions', 'S', 17, 'variation', '11:13'),
            $l(20, 'Encaissements provenant des emprunts', 'S', 17, 'variation', '16:17, 50'),
            $l(21, 'Remboursements d’emprunts', 'S', 17, 'saisie', null),
            $l(22, 'Autres (flux de trésorerie des activités de financement)', 'S', 17, 'variation', '18'),
            $l(23, 'Incidences des variations des taux de change sur les liquidités et équivalents', 'S', 17, 'saisie', null),
            $l(24, 'Autres postes des flux de trésorerie', 'S', 17, 'saisie', null),
            $l(25, 'Variation de trésorerie', 'R', null, 'total', '0001+0011+0017'),
            $l(26, 'Trésorerie au début de l’exercice', 'R', null, 'tresorerie_debut', null, 'debit'),
            $l(27, 'Trésorerie à la clôture de l’exercice', 'R', null, 'tresorerie_fin', null, 'debit'),
        ];
    }

    /**
     * Détermination du résultat fiscal : lignes saisies, sauf les totaux et le résultat comptable
     * (repris de l'état de résultat).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int, 4: ?string, 5: string, 6: string, 7: ?string}>
     */
    private static function fiscal(): array
    {
        $c = fn (int $n) => sprintf('F6005%04d', $n);
        $f = fn (string $def) => (string) preg_replace_callback('/\b\d{4}\b/', fn ($m) => $c((int) $m[0]), $def);
        $somme = fn (int $de, int $a) => implode('+', array_map(fn ($n) => sprintf('%04d', $n), range($de, $a)));
        $moins = fn (int $de, int $a) => implode('', array_map(fn ($n) => sprintf('-%04d', $n), range($de, $a)));
        // [n°, libellé, type, parent, calcul, formule]
        $lignes = [
            [1, 'Résultat net comptable après modifications comptables (nature)', 'F', null, 'total', 'F60030089'],
            [2, 'Résultat net comptable après modifications comptables (avant impôt)', 'R', null, 'total', 'F60030089+F60030077'],
            [3, 'Charges non déductibles', 'F', 2, 'total', $f($somme(4, 24))],
            [4, 'Rémunérations de l’exploitant individuel ou des associés en nom des sociétés de personnes et assimilées', 'S', 2],
            [5, 'Charges relatives aux établissements situés à l’étranger', 'S', 2],
            [6, 'Quote-part des frais de siège imputable aux établissements situés à l’étranger', 'S', 2],
            [7, 'Charges relatives aux résidences secondaires, avions et bateaux de plaisance ne faisant pas l’objet de l’exploitation', 'S', 2],
            [8, 'Charges relatives aux véhicules de tourisme d’une puissance supérieure à 9 CV ne faisant pas l’objet de l’exploitation', 'S', 2],
            [9, 'Cadeaux et frais de réception non déductibles', 'S', 2],
            [10, 'Cadeaux et frais de réception excédentaires', 'S', 2],
            [11, 'Commissions, courtages, ristournes, vacations, honoraires et rémunérations non déclarés dans la déclaration de l’employeur', 'S', 2],
            [12, 'Dons et subventions non déductibles', 'S', 2],
            [13, 'Dons et subventions excédentaires', 'S', 2],
            [14, 'Abandons de créances non déductibles', 'S', 2],
            [15, 'Pertes de change non réalisées', 'S', 2],
            [16, 'Gains de change non réalisés antérieurement non imposés', 'S', 2],
            [17, 'Intérêts servis à l’exploitant ou aux associés des sociétés de personnes et assimilées', 'S', 2],
            [18, 'Rémunérations excédentaires des titres participatifs et des comptes courants associés', 'S', 2],
            [19, 'Charges d’une valeur supérieure ou égale à 5 000 dinars payées en espèces', 'S', 2],
            [20, 'Moins-values de cession des titres des OPCVM dans la limite des dividendes réalisés', 'S', 2],
            [21, 'Impôts directs supportés au lieu et place d’autrui', 'S', 2],
            [22, 'Taxe de voyages', 'S', 2],
            [23, 'Transactions, amendes, confiscations et pénalités non déductibles', 'S', 2],
            [24, 'Dépenses excédentaires engagées pour la réalisation des opérations d’essaimage', 'S', 2],
            [25, 'Amortissements', 'R', null, 'total', $f($somme(26, 32))],
            [26, 'Amortissements non déductibles relatifs aux établissements situés à l’étranger', 'S', 25],
            [27, 'Amortissements non déductibles relatifs aux résidences secondaires, avions et bateaux de plaisance', 'S', 25],
            [28, 'Amortissements non déductibles relatifs aux véhicules de tourisme de plus de 9 CV', 'S', 25],
            [29, 'Amortissements non déductibles relatifs aux terrains et fonds de commerce', 'S', 25],
            [30, 'Amortissements non déductibles relatifs aux actifs d’une valeur ≥ 5 000 dinars payés en espèces', 'S', 25],
            [31, 'Partie des amortissements ayant dépassé la limite autorisée', 'S', 25],
            [32, 'Partie des amortissements correspondant à une période inférieure à la période autorisée (leasing, ijara)', 'S', 25],
            [33, 'Provisions', 'R', null, 'total', $f($somme(34, 38))],
            [34, 'Provisions non déductibles', 'S', 33],
            [35, 'Provisions déductibles pour créances douteuses', 'S', 33],
            [36, 'Provisions déductibles pour dépréciation des actions cotées en bourse', 'S', 33],
            [37, 'Provisions déductibles pour dépréciation des stocks destinés à la vente', 'S', 33],
            [38, 'Provisions déductibles pour risque d’exigibilité des engagements techniques (assurances)', 'S', 33],
            [39, 'Produits non comptabilisés ou insuffisamment comptabilisés (∑ 40 à 43)', 'R', null, 'total', $f($somme(40, 44))],
            [40, 'Intérêts non décomptés sur comptes courants associés et créances non commerciales', 'S', 39],
            [41, 'Intérêts insuffisamment décomptés sur comptes courants associés et créances non commerciales', 'S', 39],
            [42, 'Plus-value de cession des actifs non comptabilisée', 'S', 39],
            [43, 'Plus-value de cession des actifs insuffisamment comptabilisée', 'S', 39],
            [44, 'Autres réintégrations', 'S', 39],
            [45, 'Total des réintégrations', 'R', null, 'total', $f('0003+0025+0033+0039')],
            [46, 'Produits réalisés par les établissements situés à l’étranger', 'S', 45],
            [47, 'Reprises sur provisions réintégrées au résultat fiscal de l’année de leur constitution', 'S', 45],
            [48, 'Amortissements excédentaires réintégrés aux résultats des années antérieures', 'S', 45],
            [49, 'Gains de change réintégrés aux résultats des années antérieures', 'S', 45],
            [50, 'Gains de change non réalisés', 'S', 45],
            [51, 'Pertes de change antérieurement constatées', 'S', 45],
            [52, '50 % des salaires servis aux demandeurs d’emploi recrutés pour la première fois', 'S', 45],
            [53, 'Autres déductions', 'S', 45],
            [54, 'Total des déductions (∑ 46 à 53)', 'F', 45, 'total', $f($somme(46, 53))],
            [55, 'Résultat fiscal avant déduction des provisions (bénéfice / perte)', 'F', 45, 'total', $f('0002+0045-0054')],
            [56, 'Cas bénéficiaire : résultat fiscal = sup(55 ; 0)', 'F', 45, 'total_positif', $f('0055')],
            [57, 'Provisions pour créances douteuses', 'S', 45],
            [58, 'Provisions pour dépréciation des stocks destinés à la vente', 'S', 45],
            [59, 'Provisions pour dépréciation de la valeur des actions cotées en bourse', 'S', 45],
            [60, 'Provisions pour risques d’exigibilité des engagements techniques (assurances)', 'S', 45],
            [61, 'Résultat fiscal après déduction des provisions', 'F', 45, 'total', $f('0056'.$moins(57, 60))],
            [62, 'Déduction de la moins-value sur levée d’options de souscription par les salariés (limite 5 %)', 'S', 45],
            [63, 'Résultat fiscal après déduction des provisions et avant déduction des déficits et des amortissements', 'F', 45, 'total', $f('0061-0062')],
            [64, 'Réintégration des amortissements de l’exercice', 'S', 45],
            [65, 'Déduction des déficits reportés', 'S', 45],
            [66, 'Déduction des amortissements de l’exercice', 'S', 45],
            [67, 'Déduction des amortissements différés en périodes déficitaires', 'S', 45],
            [68, 'Résultat fiscal après déduction des provisions, des déficits et amortissements différés', 'R', null, 'total', $f('0063+0064-0065-0066-0067')],
            [69, 'Dividendes et assimilés distribués par des sociétés établies en Tunisie', 'S', 68],
            [70, 'Plus-value de cession des actions dans le cadre d’une introduction en bourse', 'S', 68],
            [71, 'Plus-value de cession des actions cotées à la BVMT détenues plus d’un an', 'S', 68],
            [72, 'Plus-value de cession d’actions et parts par l’intermédiaire des SICAR', 'S', 68],
            [73, 'Plus-value de cession des parts des fonds communs de placement à risque', 'S', 68],
            [74, 'Plus-value de cession des parts des fonds d’amorçage', 'S', 68],
            [75, 'Plus-value d’apport dans le cadre d’une fusion, d’une scission totale ou d’un apport d’entreprise individuelle', 'S', 68],
            [76, 'Plus-value d’apport d’actions ou de parts à la société mère ou holding (introduction en bourse)', 'S', 68],
            [77, 'Plus-value de cession d’une unité autonome suite au départ à la retraite ou à l’incapacité du propriétaire', 'S', 68],
            [78, 'Plus-value de cession des entreprises en difficultés économiques (règlement judiciaire)', 'S', 68],
            [79, 'Intérêts des dépôts et titres en devises ou en dinars convertibles', 'S', 68],
            [80, 'Résultat fiscal avant déduction des bénéfices provenant de l’exploitation', 'F', 68, 'total', $f('0068'.$moins(69, 79))],
            [81, 'Revenus accessoires', 'R', null, 'total', $f($somme(82, 85))],
            [82, 'Loyers', 'S', 81],
            [83, 'Revenus de capitaux mobiliers', 'S', 81],
            [84, 'Dividendes de source étrangère', 'S', 81],
            [85, 'Autres revenus accessoires', 'S', 81],
            [86, 'Gains exceptionnels', 'R', null, 'total', $f($somme(87, 90))],
            [87, 'Plus-value de cession des immeubles bâtis et non bâtis et des fonds de commerce', 'S', 86],
            [88, 'Gains de change non rattachés à l’activité principale', 'S', 86],
            [89, 'Plus-value provenant de la cession des titres', 'S', 86],
            [90, 'Autres gains exceptionnels', 'S', 86],
            [91, 'Total (revenus accessoires et gains exceptionnels)', 'R', null, 'total', $f('0081+0086')],
            [92, 'Bénéfice servant de base pour la détermination de la quote-part des bénéfices d’exploitation déductible', 'R', null, 'total', $f('0080-0091')],
            [93, 'Au titre de l’exportation', 'S', 92],
            [94, 'Au titre du développement régional', 'S', 92],
            [95, 'Au titre du développement agricole', 'S', 92],
            [96, 'Autres déductions', 'S', 92],
            [97, 'Total des déductions au titre de l’exploitation', 'R', null, 'total', $f($somme(93, 96))],
            [98, 'Bénéfice fiscal après déduction des bénéfices au titre de l’exploitation', 'F', 97, 'total', $f('0080-0097')],
            [99, 'Déduction des revenus réinvestis', 'S', 97],
            [100, 'Réintégration du cinquième de la plus-value de fusion, scission ou apport (société absorbante ou bénéficiaire)', 'S', 97],
            [101, 'Résultat imposable', 'R', null, 'total', $f('0098-0099+0100')],
            [102, 'Cas déficitaire : résultat fiscal = inf(55 ; 0)', 'F', 101, 'total_negatif', $f('0055')],
            [103, 'Réintégration des amortissements de l’exercice', 'FS', 101],
            [104, 'Déduction des déficits reportés', 'FS', 101],
            [105, 'Déduction des amortissements de l’exercice', 'FS', 101],
            [106, 'Déduction des amortissements différés en périodes déficitaires', 'FS', 101],
            [107, 'Résultat fiscal (déficit reportable)', 'R', null, 'total', $f('0102+0103-0104-0105-0106')],
            [108, 'Autre résultat imposable (bénéfice à l’exportation, période supérieure à 10 ans) (N−1)', 'R', null, 'saisie', null],
        ];

        return array_map(fn ($x) => [
            $c($x[0]), $x[1], $x[2], $x[3] === null ? 0 : 1, $x[3] === null ? null : $c($x[3]), $x[4] ?? 'saisie', 'credit', $x[5] ?? null,
        ], $lignes);
    }
}
