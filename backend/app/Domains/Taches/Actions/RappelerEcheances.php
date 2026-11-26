<?php

namespace App\Domains\Taches\Actions;

use App\Domains\Taches\Models\Tache;
use App\Domains\Taches\Notifications\NotificationTache;

/**
 * Rappel quotidien (commande « taches:rappels », planifiée chaque matin) : chaque tâche ouverte
 * arrivée à échéance ou en retard prévient son assigné, une fois par jour au plus.
 */
final class RappelerEcheances
{
    public function executer(): int
    {
        $n = 0;
        Tache::withoutGlobalScopes()->whereIn('statut', Tache::OUVERTS)->whereNotNull('assignee_id')
            ->whereDate('echeance', '<=', now()->toDateString())
            ->where(fn ($q) => $q->whereNull('rappel_le')->orWhereDate('rappel_le', '<', now()->toDateString()))
            ->with(['assignee', 'entreprise'])->chunkById(200, function ($taches) use (&$n) {
                foreach ($taches as $t) {
                    $t->assignee?->notify(NotificationTache::echeance($t));
                    $t->forceFill(['rappel_le' => now()])->save();
                    $n++;
                }
            });

        return $n;
    }
}
