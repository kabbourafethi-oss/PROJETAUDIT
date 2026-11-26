<?php

namespace Database\Factories;

use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exercice>
 */
class ExerciceFactory extends Factory
{
    protected $model = Exercice::class;

    public function definition(): array
    {
        return [
            'entreprise_id' => Entreprise::factory(),
            'cabinet_id' => fn (array $attrs) => Entreprise::withoutGlobalScopes()->find($attrs['entreprise_id'])?->cabinet_id,
            'code' => '2026',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => StatutExercice::Ouvert,
        ];
    }

    /** Exercice civil de l'année donnée. */
    public function annee(int $annee): static
    {
        return $this->state(fn () => [
            'code' => (string) $annee,
            'date_debut' => "{$annee}-01-01",
            'date_fin' => "{$annee}-12-31",
        ]);
    }
}
