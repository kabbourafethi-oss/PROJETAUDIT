<?php

namespace App\Domains\Accounting\Models;

use App\Domains\Accounting\Enums\FormuleModele;
use App\Domains\Accounting\Enums\SensCompte;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $modele_ecriture_id
 * @property int $ordre
 * @property int|null $compte_id
 * @property SensCompte $sens
 * @property FormuleModele $formule
 * @property string|null $taux_taxe_code
 * @property string|null $libelle
 * @property string|null $coefficient part du montant saisi (formule « prorata »)
 */
class LigneModeleEcriture extends Model
{
    protected $table = 'lignes_modele_ecriture';

    public $timestamps = false;

    protected $fillable = ['modele_ecriture_id', 'ordre', 'compte_id', 'sens', 'formule', 'coefficient', 'taux_taxe_code', 'libelle'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'sens' => SensCompte::class, 'formule' => FormuleModele::class, 'coefficient' => 'decimal:8'];
    }

    /** @return BelongsTo<Compte, $this> */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
