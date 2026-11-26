<?php

namespace App\Domains\Integration\Models;

use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'intégration d'un dossier : écriture générée pour une pièce externe d'un type donné.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property int $type_modele_id
 * @property string $code
 * @property string $libelle
 * @property string $libelle_ecriture
 * @property int $journal_id
 * @property bool $par_defaut
 * @property bool $actif
 * @property-read TypeModeleIntegration $type
 * @property-read Journal $journal
 * @property-read Collection<int, LigneModeleIntegration> $lignes
 */
class ModeleIntegration extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'modeles_integration';

    protected $attributes = ['par_defaut' => false, 'actif' => true];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'type_modele_id', 'code', 'libelle', 'libelle_ecriture', 'journal_id', 'par_defaut', 'actif'];

    protected function casts(): array
    {
        return ['par_defaut' => 'boolean', 'actif' => 'boolean'];
    }

    /** @return BelongsTo<TypeModeleIntegration, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TypeModeleIntegration::class, 'type_modele_id');
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return HasMany<LigneModeleIntegration, $this> */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneModeleIntegration::class)->orderBy('ordre');
    }
}
