<?php

namespace App\Domains\Documents\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Famille du classeur de documents (Achat, Vente, Banque…).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property string|null $journal_code
 */
class FamilleDocument extends Model
{
    use BelongsToCabinet;

    protected $table = 'familles_documents';

    protected $fillable = ['cabinet_id', 'code', 'libelle', 'ordre', 'journal_code'];

    protected function casts(): array
    {
        return ['ordre' => 'integer'];
    }

    /** @return HasMany<TypeDocument, $this> */
    public function types(): HasMany
    {
        return $this->hasMany(TypeDocument::class)->orderBy('libelle');
    }
}
