<?php

namespace App\Domains\Dashboard\Services;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Cache des indicateurs du tableau de bord (5 minutes), invalidé par cabinet.
 *
 * Invalidation par « version » : chaque événement métier (écriture, lettrage, relevé…)
 * incrémente la version du cabinet, ce qui rend obsolètes toutes ses clés d'un coup,
 * sans dépendre des « tags » (non supportés par tous les drivers de cache).
 */
final class CacheDashboard
{
    public const DUREE = 300;

    /**
     * @template T
     *
     * @param  Closure(): T  $calcul
     * @return T
     */
    public static function memoriser(int $cabinetId, string $cle, Closure $calcul): mixed
    {
        return Cache::remember("dashboard:{$cabinetId}:v".self::version($cabinetId).":{$cle}", self::DUREE, $calcul);
    }

    public static function invalider(int $cabinetId): void
    {
        Cache::forever("dashboard:{$cabinetId}:version", self::version($cabinetId) + 1);
    }

    private static function version(int $cabinetId): int
    {
        return (int) Cache::get("dashboard:{$cabinetId}:version", 0);
    }
}
