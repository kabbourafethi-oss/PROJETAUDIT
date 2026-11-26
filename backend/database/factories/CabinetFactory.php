<?php

namespace Database\Factories;

use App\Domains\Core\Models\Cabinet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cabinet>
 */
class CabinetFactory extends Factory
{
    protected $model = Cabinet::class;

    public function definition(): array
    {
        return [
            'nom' => 'Cabinet '.fake('fr_FR')->lastName(),
            'matricule_fiscal' => MatriculeFiscal::aleatoire(),
            'adresse' => fake('fr_FR')->streetAddress().', Tunis',
            'telephone' => '+216 71 '.fake()->numerify('### ###'),
            'email' => fake()->unique()->companyEmail(),
            'parametres' => ['seuil_alerte_releve_jours' => 45],
        ];
    }
}
