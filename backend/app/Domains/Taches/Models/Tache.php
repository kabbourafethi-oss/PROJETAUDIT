<?php

namespace App\Domains\Taches\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Tâche du cabinet (« Mes tâches », tickets) : éventuellement liée à un dossier, assignée,
 * avec échéance, priorité, statut et commentaires.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int|null $entreprise_id
 * @property string $titre
 * @property string|null $description
 * @property int|null $assignee_id
 * @property int|null $cree_par
 * @property Carbon|null $echeance
 * @property string $priorite basse | normale | haute | urgente
 * @property string $statut ouverte | en_cours | terminee | annulee
 * @property string $origine manuelle | controle
 * @property string|null $cle_origine
 * @property string|null $lien
 * @property Carbon|null $terminee_le
 * @property Carbon|null $rappel_le
 * @property Carbon|null $created_at
 * @property-read Entreprise|null $entreprise
 * @property-read User|null $assignee
 * @property-read User|null $auteur
 */
class Tache extends Model
{
    use BelongsToCabinet;

    public const PRIORITES = ['basse' => 'Basse', 'normale' => 'Normale', 'haute' => 'Haute', 'urgente' => 'Urgente'];

    public const STATUTS = ['ouverte' => 'Ouverte', 'en_cours' => 'En cours', 'terminee' => 'Terminée', 'annulee' => 'Annulée'];

    /** Statuts d'une tâche à faire. */
    public const OUVERTS = ['ouverte', 'en_cours'];

    protected $table = 'taches';

    protected $attributes = ['priorite' => 'normale', 'statut' => 'ouverte', 'origine' => 'manuelle'];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'titre', 'description', 'assignee_id', 'cree_par', 'echeance', 'priorite', 'statut',
        'origine', 'cle_origine', 'lien', 'terminee_le', 'rappel_le',
    ];

    protected function casts(): array
    {
        return ['echeance' => 'date', 'terminee_le' => 'datetime', 'rappel_le' => 'datetime'];
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /** @return HasMany<CommentaireTache, $this> */
    public function commentaires(): HasMany
    {
        return $this->hasMany(CommentaireTache::class)->orderBy('id');
    }

    public function estOuverte(): bool
    {
        return in_array($this->statut, self::OUVERTS, true);
    }
}
