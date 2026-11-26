<?php

namespace App\Domains\Integration\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;

/**
 * Type de modèle d'intégration du cabinet (Achat marchandises, Encaissement banque…).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $code
 * @property string $libelle
 * @property string $famille ACHAT | VENTE | AUTRES | RS_ACHAT | RS_VENTE
 * @property string $nature achat | avoir_achat | vente | avoir_vente | encaissement | decaissement | rs_achat | rs_vente
 * @property string|null $compte_defaut
 * @property string|null $journal_defaut
 */
class TypeModeleIntegration extends Model
{
    use BelongsToCabinet;

    protected $table = 'types_modeles_integration';

    public $timestamps = false;

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'famille', 'nature', 'compte_defaut', 'journal_defaut'];

    /** Nature d'avoir : les sens des lignes sont inversés à la génération. */
    public function estAvoir(): bool
    {
        return str_starts_with($this->nature, 'avoir_');
    }
}
