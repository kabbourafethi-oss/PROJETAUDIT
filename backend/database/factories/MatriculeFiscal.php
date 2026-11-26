<?php

namespace Database\Factories;

/**
 * Génère des matricules fiscaux fictifs au format tunisien 1234567/A/M/000.
 */
final class MatriculeFiscal
{
    public static function aleatoire(): string
    {
        return sprintf(
            '%07d/%s/%s/000',
            random_int(1000000, 1999999),
            chr(random_int(65, 90)),
            fake()->randomElement(['A', 'B', 'D', 'M', 'N', 'P']),
        );
    }
}
