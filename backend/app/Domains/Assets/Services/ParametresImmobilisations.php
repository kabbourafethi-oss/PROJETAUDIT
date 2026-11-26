<?php

namespace App\Domains\Assets\Services;

use App\Domains\Core\Models\Cabinet;

/**
 * Paramètres des immobilisations (cabinets.parametres['immobilisations']).
 *
 * ⚠ Valeurs par défaut À FAIRE VÉRIFIER (docs/SEEDS_A_VERIFIER.md) : coefficients du dégressif
 *   selon la durée, comptes de plus-value / moins-value de cession, règle de prorata.
 */
final class ParametresImmobilisations
{
    /**
     * @return array{coefficients_degressif: list<array{duree_min: int, duree_max: ?int, coefficient: string}>, compte_plus_value: string, compte_moins_value: string}
     */
    public static function defauts(): array
    {
        return [
            'coefficients_degressif' => [
                ['duree_min' => 3, 'duree_max' => 4, 'coefficient' => '1.5'],
                ['duree_min' => 5, 'duree_max' => 6, 'coefficient' => '2'],
                ['duree_min' => 7, 'duree_max' => null, 'coefficient' => '2.5'],
            ],
            'compte_plus_value' => '731',
            'compte_moins_value' => '634',
        ];
    }

    /** @return array{coefficients_degressif: list<array{duree_min: int, duree_max: ?int, coefficient: string}>, compte_plus_value: string, compte_moins_value: string} */
    public static function pour(Cabinet $cabinet): array
    {
        /** @var array{coefficients_degressif: list<array{duree_min: int, duree_max: ?int, coefficient: string}>, compte_plus_value: string, compte_moins_value: string} $p */
        $p = array_merge(self::defauts(), (array) ($cabinet->parametres['immobilisations'] ?? []));

        return $p;
    }

    /** Coefficient dégressif applicable à une durée (null : dégressif non autorisé, ex. moins de 3 ans). */
    public static function coefficient(Cabinet $cabinet, int $duree): ?string
    {
        foreach (self::pour($cabinet)['coefficients_degressif'] as $c) {
            if ($duree >= $c['duree_min'] && ($c['duree_max'] === null || $duree <= $c['duree_max'])) {
                return $c['coefficient'];
            }
        }

        return null;
    }
}
