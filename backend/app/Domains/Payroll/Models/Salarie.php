<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Salarié d'un dossier.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $matricule
 * @property string $nom
 * @property string $prenom
 * @property Carbon $date_embauche
 * @property Carbon|null $date_sortie
 * @property string $regime
 * @property string $type_paie
 * @property string $salaire_base
 * @property string $taux_horaire
 * @property string|null $heures_mensuelles
 * @property bool $chef_famille
 * @property int $enfants_charge
 * @property int $enfants_etudiants
 * @property int $enfants_handicapes
 * @property int|null $modele_bulletin_id
 * @property bool $actif
 */
class Salarie extends Model
{
    use BelongsToCabinet, BelongsToDossier, LogsActivity, SoftDeletes;

    protected $table = 'salaries';

    protected $attributes = ['regime' => 'CNSS_RG', 'type_paie' => 'mensuelle', 'salaire_base' => '0.000', 'taux_horaire' => '0.000', 'chef_famille' => false, 'enfants_charge' => 0, 'enfants_etudiants' => 0, 'enfants_handicapes' => 0, 'mode_paiement' => 'virement', 'actif' => true];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'matricule', 'nom', 'prenom', 'cin', 'date_naissance', 'matricule_cnss', 'date_embauche', 'date_sortie',
        'qualification', 'fonction', 'departement', 'type_contrat', 'convention_id', 'categorie', 'echelon', 'regime', 'type_paie', 'salaire_base', 'taux_horaire', 'heures_mensuelles',
        'chef_famille', 'enfants_charge', 'enfants_etudiants', 'enfants_handicapes', 'modele_bulletin_id', 'rib', 'banque', 'mode_paiement', 'actif',
    ];

    protected function casts(): array
    {
        return [
            'date_naissance' => 'date', 'date_embauche' => 'date', 'date_sortie' => 'date',
            'salaire_base' => 'decimal:3', 'taux_horaire' => 'decimal:3', 'heures_mensuelles' => 'decimal:2',
            'chef_famille' => 'boolean', 'enfants_charge' => 'integer', 'enfants_etudiants' => 'integer', 'enfants_handicapes' => 'integer', 'actif' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    /** @return BelongsTo<ModeleBulletin, $this> */
    public function modeleBulletin(): BelongsTo
    {
        return $this->belongsTo(ModeleBulletin::class);
    }

    public function nomComplet(): string
    {
        return trim("{$this->nom} {$this->prenom}");
    }
}
