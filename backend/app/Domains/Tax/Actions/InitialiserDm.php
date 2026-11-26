<?php

namespace App\Domains\Tax\Actions;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Tax\Data\RubriquesDmParDefaut;
use App\Domains\Tax\Models\ParametresDm;
use App\Domains\Tax\Models\RubriqueDm;

/**
 * Installe la configuration DM par défaut d'un dossier (idempotent : l'existant est conservé).
 */
final class InitialiserDm
{
    public function executer(Entreprise $entreprise): int
    {
        $base = ['cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id];
        ParametresDm::withoutGlobalScopes()->firstOrCreate($base);

        $crees = 0;
        foreach (RubriquesDmParDefaut::rubriques() as $r) {
            $rubrique = RubriqueDm::withoutGlobalScopes()->firstOrCreate($base + ['code' => $r['code']], $r);
            $crees += (int) $rubrique->wasRecentlyCreated;
        }

        return $crees;
    }
}
