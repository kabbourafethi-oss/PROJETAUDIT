<?php

namespace App\Domains\Payroll\Enums;

/**
 * Types d'opérandes (repris de Kompta : Prédéfini, Calcul, Test, Tranche, Cumulé, complétés des
 * sources de données du moteur). Structure de `definition` pour chaque type :
 *
 *  constante   : { valeur: "2000" }
 *  salarie     : { champ: "salaire_base" | "taux_horaire" | "heures_mensuelles" | "chef_famille"
 *                  | "enfants_charge" | "enfants_etudiants" | "enfants_handicapes" | "anciennete_mois" }
 *  saisie      : { defaut: "0" }                    élément variable saisi sur le bulletin du mois
 *  parametre   : { cle: "mode_irpp_ajuste" | "mois_reference" | "taux_accident_travail" | "taux_tfp"
 *                  | "mois" | "mois_restants" }
 *  taux_social : { code: "REGIME" | "FOPROLOS"…, part: "salarial" | "patronal" }   (en %)
 *  cumul       : { portee: "courant" | "annuel", source: "brut" | "cot_sal" | "cot_pat" | "imposable"
 *                  | "net" | "R:<code rubrique>" }  (annuel = bulletins validés antérieurs de l'année)
 *  calcul      : { lignes: [{ op: "+"|"-"|"*"|"/", valeur: "<opérande ou nombre>" }], arrondi: 3|null }
 *  test        : { conditions: [{ gauche, comparateur: "<"|"<="|"="|">="|">"|"<>", droite, lien: "ET"|"OU" }],
 *                  alors: "<opérande ou nombre>", sinon: "<opérande ou nombre>" }
 *  tranche     : { base: "<opérande>", mode: "progressif" | "valeur",
 *                  lignes: [{ de: "0", a: "5000" | null, taux: "15" }] }
 *                progressif : Σ (part de la base dans la tranche × taux %) ; valeur : taux de la tranche atteinte
 */
enum TypeOperande: string
{
    case Constante = 'constante';
    case Salarie = 'salarie';
    case Saisie = 'saisie';
    case Parametre = 'parametre';
    case TauxSocial = 'taux_social';
    case Cumul = 'cumul';
    case Calcul = 'calcul';
    case Test = 'test';
    case Tranche = 'tranche';

    public function libelle(): string
    {
        return match ($this) {
            self::Constante => 'Prédéfini (constante)',
            self::Salarie => 'Donnée du salarié',
            self::Saisie => 'Élément saisi du mois',
            self::Parametre => 'Paramètre de paie',
            self::TauxSocial => 'Taux social',
            self::Cumul => 'Cumulé',
            self::Calcul => 'Calcul',
            self::Test => 'Test',
            self::Tranche => 'Tranche',
        };
    }
}
