<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Montants en TND (3 décimales). Toute l'arithmétique passe par brick/math : jamais de float.
 */
final class Montant
{
    public const DECIMALES = 3;

    /** Convertit une saisie ("1 234,5", "1234.500", 12, null) en BigDecimal à 3 décimales. */
    public static function de(string|int|BigDecimal|null $valeur): BigDecimal
    {
        if ($valeur instanceof BigDecimal) {
            return $valeur->toScale(self::DECIMALES, RoundingMode::HalfUp);
        }
        if ($valeur === null || $valeur === '') {
            return BigDecimal::zero()->toScale(self::DECIMALES);
        }

        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], (string) $valeur);

        try {
            return BigDecimal::of($texte)->toScale(self::DECIMALES, RoundingMode::HalfUp);
        } catch (MathException) {
            throw new InvalidArgumentException("Montant invalide : « {$valeur} »");
        }
    }

    /** Représentation canonique pour la base et l'API : "1234.500". */
    public static function texte(BigDecimal $valeur): string
    {
        return (string) $valeur->toScale(self::DECIMALES, RoundingMode::HalfUp);
    }

    /**
     * @param  iterable<string|int|BigDecimal|null>  $valeurs
     */
    public static function somme(iterable $valeurs): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($valeurs as $v) {
            $total = $total->plus(self::de($v));
        }

        return $total->toScale(self::DECIMALES);
    }

    /** Applique un taux en pourcentage ("19" → 19 %), arrondi au millime. */
    public static function pourcentage(BigDecimal $base, string $taux): BigDecimal
    {
        return $base->multipliedBy(BigDecimal::of($taux))
            ->dividedBy(100, self::DECIMALES, RoundingMode::HalfUp);
    }
}
