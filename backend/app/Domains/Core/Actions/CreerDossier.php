<?php

namespace App\Domains\Core\Actions;

use App\Domains\Accounting\Actions\AppliquerModeles;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Devise;
use App\Domains\Core\Models\Entreprise;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Crée un dossier complet : entreprise + premier exercice (avec périodes)
 * + copie des modèles du cabinet + affectation des collaborateurs.
 */
final class CreerDossier
{
    public function __construct(
        private readonly CreerExercice $creerExercice,
        private readonly AppliquerModeles $appliquerModeles,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  attributs de l'entreprise
     * @param  array{code: string, date_debut: string, date_fin: string}  $exercice
     * @param  list<int>  $collaborateurs
     */
    public function executer(Cabinet $cabinet, array $donnees, array $exercice, bool $appliquerModeles = true, array $collaborateurs = []): Entreprise
    {
        return DB::transaction(function () use ($cabinet, $donnees, $exercice, $appliquerModeles, $collaborateurs) {
            $donnees['devise_id'] ??= Devise::withoutGlobalScopes()
                ->where('cabinet_id', $cabinet->id)->where('code', 'TND')->value('id');

            $entreprise = Entreprise::withoutGlobalScopes()->create(['cabinet_id' => $cabinet->id] + $donnees);

            $this->creerExercice->executer(
                $entreprise,
                $exercice['code'],
                Carbon::parse($exercice['date_debut']),
                Carbon::parse($exercice['date_fin']),
            );

            if ($appliquerModeles) {
                $this->appliquerModeles->executer($entreprise);
            }

            if ($collaborateurs !== []) {
                $entreprise->collaborateurs()->sync($collaborateurs);
            }

            return $entreprise;
        });
    }
}
