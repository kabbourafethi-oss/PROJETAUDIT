<?php

namespace App\Domains\Accounting\Services\Lettrage;

/**
 * Codes de lettrage : AA, AB, …, AZ, BA, …, ZZ, AAA, … (base 26 bijective, 2 lettres minimum).
 */
final class CodeLettrage
{
    /** Rang 0 → « AA », 25 → « AZ », 26 → « BA », 675 → « ZZ », 676 → « AAA ». */
    public static function depuisRang(int $rang): string
    {
        $longueur = 2;
        $capacite = 26 ** 2;
        while ($rang >= $capacite) {
            $rang -= $capacite;
            $longueur++;
            $capacite = 26 ** $longueur;
        }

        $code = '';
        for ($i = 0; $i < $longueur; $i++) {
            $code = chr(65 + $rang % 26).$code;
            $rang = intdiv($rang, 26);
        }

        return $code;
    }

    public static function rang(string $code): int
    {
        $longueur = strlen($code);
        $decalage = 0;
        for ($l = 2; $l < $longueur; $l++) {
            $decalage += 26 ** $l;
        }

        $valeur = 0;
        foreach (str_split(strtoupper($code)) as $lettre) {
            $valeur = $valeur * 26 + (ord($lettre) - 65);
        }

        return $decalage + $valeur;
    }

    /** Code suivant le plus grand code existant (ou « AA »). */
    public static function suivant(?string $dernier): string
    {
        return $dernier === null ? 'AA' : self::depuisRang(self::rang($dernier) + 1);
    }
}
