<?php

namespace App\Domains\Assets\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * Modèle de famille d'immobilisation du cabinet (copié dans chaque dossier).
 *
 * @property int $id
 * @property string $code
 * @property string $libelle
 * @property string $compte_immobilisation
 * @property string $compte_amortissement
 * @property string $compte_dotation
 * @property int $duree_annees
 * @property string $methode
 */
class ModeleFamilleImmobilisation extends Model
{
    use BelongsToCabinet;

    protected $table = 'modeles_familles_immobilisation';

    protected $attributes = ['methode' => 'lineaire'];

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'compte_immobilisation', 'compte_amortissement', 'compte_dotation', 'duree_annees', 'methode'];

    protected function casts(): array
    {
        return ['duree_annees' => 'integer'];
    }
}
