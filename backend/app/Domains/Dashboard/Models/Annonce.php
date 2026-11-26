<?php

namespace App\Domains\Dashboard\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Annonce du cabinet (webinaire, nouveauté…) affichée en bannière ou en popup sur le tableau de bord.
 *
 * @property int $id
 * @property string $titre
 * @property string $contenu
 * @property string|null $lien
 * @property string|null $libelle_lien
 * @property string $affichage
 * @property Carbon $debut
 * @property Carbon|null $fin
 * @property bool $actif
 */
class Annonce extends Model
{
    use BelongsToCabinet;

    protected $table = 'annonces';

    protected $attributes = ['affichage' => 'banniere', 'actif' => true];

    protected $fillable = ['cabinet_id', 'titre', 'contenu', 'lien', 'libelle_lien', 'affichage', 'debut', 'fin', 'actif'];

    protected function casts(): array
    {
        return ['debut' => 'date', 'fin' => 'date', 'actif' => 'boolean'];
    }

    /** @return BelongsToMany<User, $this> */
    public function masqueesPar(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('masquee_jusqu_au')->withTimestamps();
    }

    /**
     * Annonces en cours, non masquées par l'utilisateur (ou dont le report est échu).
     *
     * @param  Builder<Annonce>  $query
     */
    public function scopeVisiblesPour(Builder $query, User $user): void
    {
        $aujourdhui = now()->toDateString();

        $query->where('actif', true)
            ->whereDate('debut', '<=', $aujourdhui)
            ->where(fn (Builder $q) => $q->whereNull('fin')->orWhereDate('fin', '>=', $aujourdhui))
            ->whereDoesntHave('masqueesPar', fn (Builder $q) => $q->whereKey($user->id)
                ->where(fn (Builder $w) => $w->whereNull('annonce_user.masquee_jusqu_au')->orWhere('annonce_user.masquee_jusqu_au', '>', now())));
    }
}
