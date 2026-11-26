<?php

namespace App\Domains\Dashboard\Services;

use App\Domains\Core\Models\Cabinet;

/**
 * Paramètres du cabinet utilisés par le tableau de bord (stockés dans cabinets.parametres).
 *
 * ⚠ Les échéances fiscales par défaut sont À FAIRE VÉRIFIER (docs/SEEDS_A_VERIFIER.md) :
 *   le cabinet peut les modifier ; elles ne sont jamais codées dans les calculs.
 */
final class ParametresCabinet
{
    public const SEUIL_RELEVE_DEFAUT = 45;

    /**
     * Échéances récurrentes : « jour » du mois, « mois » concernés (null = tous les mois).
     *
     * @return list<array{code: string, libelle: string, jour: int, mois: list<int>|null}>
     */
    public static function echeancesParDefaut(): array
    {
        return [
            ['code' => 'DM', 'libelle' => 'Déclaration mensuelle (TVA, retenues, TFP, FOPROLOS)', 'jour' => 28, 'mois' => null],
            ['code' => 'CNSS', 'libelle' => 'Déclaration trimestrielle CNSS', 'jour' => 15, 'mois' => [1, 4, 7, 10]],
            ['code' => 'ACOMPTE', 'libelle' => 'Acompte provisionnel', 'jour' => 28, 'mois' => [6, 9, 12]],
            ['code' => 'DECL_EMP', 'libelle' => "Déclaration d'employeur", 'jour' => 28, 'mois' => [2]],
            ['code' => 'IS', 'libelle' => "Déclaration annuelle de l'impôt sur les sociétés", 'jour' => 25, 'mois' => [3]],
        ];
    }

    public static function seuilReleve(Cabinet $cabinet): int
    {
        return (int) ($cabinet->parametres['seuil_alerte_releve_jours'] ?? self::SEUIL_RELEVE_DEFAUT);
    }

    /** @return list<array{code: string, libelle: string, jour: int, mois: list<int>|null}> */
    public static function echeances(Cabinet $cabinet): array
    {
        /** @var list<array{code: string, libelle: string, jour: int, mois: list<int>|null}> $e */
        $e = $cabinet->parametres['echeances'] ?? self::echeancesParDefaut();

        return $e;
    }
}
