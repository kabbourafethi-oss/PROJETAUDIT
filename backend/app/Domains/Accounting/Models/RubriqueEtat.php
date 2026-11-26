<?php

namespace App\Domains\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Rubrique d'un modèle d'état : titre, valeur calculée sur des plages de comptes, ou total.
 *
 * @property int $id
 * @property int $modele_etat_id
 * @property int $ordre
 * @property string $code
 * @property string $libelle
 * @property int $niveau
 * @property string $type titre | solde | mouvement | variation | tresorerie | tresorerie_debut | tresorerie_fin | total
 * @property string $sens debit | credit
 * @property string|null $plages
 * @property string|null $formule
 * @property string|null $note
 * @property bool $gras
 */
class RubriqueEtat extends Model
{
    protected $table = 'rubriques_etats';

    public $timestamps = false;

    protected $attributes = ['niveau' => 1, 'sens' => 'debit', 'gras' => false];

    protected $fillable = ['modele_etat_id', 'ordre', 'code', 'libelle', 'niveau', 'type', 'sens', 'plages', 'formule', 'note', 'gras'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'niveau' => 'integer', 'gras' => 'boolean'];
    }
}
