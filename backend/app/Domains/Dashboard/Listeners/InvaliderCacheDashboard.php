<?php

namespace App\Domains\Dashboard\Listeners;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Lettrage;
use App\Domains\Bank\Models\CompteBancaire;
use App\Domains\Bank\Models\LigneReleve;
use App\Domains\Bank\Models\Releve;
use App\Domains\Dashboard\Services\CacheDashboard;

/**
 * Branche l'invalidation du cache du tableau de bord sur les événements métier :
 * écriture créée / modifiée / supprimée, lettrage, relevé importé, ligne de relevé traitée.
 */
final class InvaliderCacheDashboard
{
    public static function enregistrer(): void
    {
        $parCabinet = fn ($m) => CacheDashboard::invalider((int) $m->cabinet_id);

        foreach ([Ecriture::class, Lettrage::class, Releve::class] as $modele) {
            $modele::saved($parCabinet);
            $modele::deleted($parCabinet);
        }

        // Les lignes de relevé n'ont pas de cabinet_id propre : on passe par le compte bancaire
        LigneReleve::saved(function (LigneReleve $l) {
            $cabinet = CompteBancaire::withoutGlobalScopes()->whereKey($l->compte_bancaire_id)->value('cabinet_id');
            if ($cabinet) {
                CacheDashboard::invalider((int) $cabinet);
            }
        });
    }
}
