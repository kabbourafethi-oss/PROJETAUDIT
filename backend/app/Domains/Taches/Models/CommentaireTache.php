<?php

namespace App\Domains\Taches\Models;

use App\Domains\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Commentaire d'une tâche.
 *
 * @property int $id
 * @property int $tache_id
 * @property int|null $user_id
 * @property string $texte
 * @property-read User|null $auteur
 */
class CommentaireTache extends Model
{
    protected $table = 'commentaires_taches';

    protected $fillable = ['tache_id', 'user_id', 'texte'];

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
