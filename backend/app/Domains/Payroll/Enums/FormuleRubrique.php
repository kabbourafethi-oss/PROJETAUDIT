<?php

namespace App\Domains\Payroll\Enums;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Les 16 formules de rubrique de Kompta, combinant Nombre (N), Base (B) et Taux (T).
 * Le taux est exprimé en pourcentage : il intervient toujours comme T / 100.
 */
enum FormuleRubrique: string
{
    case NB = 'NB';           // Nombre × Base
    case NT = 'NT';           // Nombre × Taux
    case NBT = 'NBT';         // Nombre × Base × Taux
    case BT = 'BT';           // Base × Taux
    case N_B = 'N_B';         // Nombre / Base
    case N_T = 'N_T';         // Nombre / Taux
    case N_B_T = 'N_B_T';     // Nombre / Base / Taux
    case B_T = 'B_T';         // Base / Taux
    case N_B_XT = 'N_B_XT';   // Nombre / Base × Taux
    case NB_T = 'NB_T';       // Nombre × Base / Taux
    case T_B = 'T_B';         // Taux / Base
    case T_N = 'T_N';         // Taux / Nombre
    case T_N_B = 'T_N_B';     // Taux / Nombre / Base
    case T_N_XB = 'T_N_XB';   // Taux / Nombre × Base
    case MONTANT = 'MONTANT'; // Montant tel quel (Base)
    case N = 'N';             // Nombre

    private const ECHELLE = 10;

    public function libelle(): string
    {
        return match ($this) {
            self::NB => 'Nombre × Base',
            self::NT => 'Nombre × Taux',
            self::NBT => 'Nombre × Base × Taux',
            self::BT => 'Base × Taux',
            self::N_B => 'Nombre / Base',
            self::N_T => 'Nombre / Taux',
            self::N_B_T => 'Nombre / Base / Taux',
            self::B_T => 'Base / Taux',
            self::N_B_XT => 'Nombre / Base × Taux',
            self::NB_T => 'Nombre × Base / Taux',
            self::T_B => 'Taux / Base',
            self::T_N => 'Taux / Nombre',
            self::T_N_B => 'Taux / Nombre / Base',
            self::T_N_XB => 'Taux / Nombre × Base',
            self::MONTANT => 'Montant tel quel',
            self::N => 'Nombre',
        };
    }

    /**
     * Termes utilisés par la formule (pour la saisie et le contrôle des rubriques).
     *
     * @return list<string>
     */
    public function termes(): array
    {
        return match ($this) {
            self::NB, self::N_B => ['nombre', 'base'],
            self::NT, self::N_T, self::T_N => ['nombre', 'taux'],
            self::BT, self::B_T, self::T_B => ['base', 'taux'],
            self::MONTANT => ['base'],
            self::N => ['nombre'],
            default => ['nombre', 'base', 'taux'],
        };
    }

    /** Montant non arrondi. Une division par zéro donne zéro (rubrique sans objet ce mois-ci). */
    public function calculer(BigDecimal $n, BigDecimal $b, BigDecimal $t): BigDecimal
    {
        $t = $t->dividedBy(100, self::ECHELLE, RoundingMode::HalfUp);
        $div = fn (BigDecimal $a, BigDecimal $d): BigDecimal => $d->isZero() ? BigDecimal::zero() : $a->dividedBy($d, self::ECHELLE, RoundingMode::HalfUp);

        return match ($this) {
            self::NB => $n->multipliedBy($b),
            self::NT => $n->multipliedBy($t),
            self::NBT => $n->multipliedBy($b)->multipliedBy($t),
            self::BT => $b->multipliedBy($t),
            self::N_B => $div($n, $b),
            self::N_T => $div($n, $t),
            self::N_B_T => $div($div($n, $b), $t),
            self::B_T => $div($b, $t),
            self::N_B_XT => $div($n, $b)->multipliedBy($t),
            self::NB_T => $div($n->multipliedBy($b), $t),
            self::T_B => $div($t, $b),
            self::T_N => $div($t, $n),
            self::T_N_B => $div($div($t, $n), $b),
            self::T_N_XB => $div($t, $n)->multipliedBy($b),
            self::MONTANT => $b,
            self::N => $n,
        };
    }
}
