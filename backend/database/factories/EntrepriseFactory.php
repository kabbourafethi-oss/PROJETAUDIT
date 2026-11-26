<?php

namespace Database\Factories;

use App\Domains\Core\Enums\RegimeFiscal;
use App\Domains\Core\Enums\StatutEntreprise;
use App\Domains\Core\Models\Cabinet;
use App\Domains\Core\Models\Entreprise;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Entreprise>
 */
class EntrepriseFactory extends Factory
{
    protected $model = Entreprise::class;

    public function definition(): array
    {
        $nom = fake('fr_FR')->company();

        return [
            'cabinet_id' => Cabinet::factory(),
            'code' => strtoupper(fake()->unique()->bothify('D-####')),
            'raison_sociale' => strtoupper($nom).' SARL',
            'nom_commercial' => $nom,
            'matricule_fiscal' => MatriculeFiscal::aleatoire(),
            'rne' => fake()->numerify('#######'),
            'regime_fiscal' => RegimeFiscal::Reel,
            'assujetti_tva' => true,
            'adresse' => fake('fr_FR')->streetAddress(),
            'ville' => fake()->randomElement(['Tunis', 'Sfax', 'Sousse', 'Nabeul', 'Bizerte', 'Monastir']),
            'date_creation' => fake()->dateTimeBetween('-15 years', '-1 year'),
            'capital' => fake()->randomElement(['1000.000', '10000.000', '50000.000', '100000.000']),
            'statut' => StatutEntreprise::Actif,
            'couleur' => fake()->hexColor(),
        ];
    }
}
