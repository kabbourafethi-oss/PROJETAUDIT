<?php

namespace App\Domains\Documents\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Type de document (Facture achat, Relevé bancaire…), rangé dans une famille du classeur.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int|null $famille_document_id
 * @property string $code
 * @property string $libelle
 * @property string|null $nature achat | avoir_achat | vente | avoir_vente
 * @property string|null $journal_code
 * @property bool $actif
 * @property-read FamilleDocument|null $famille
 */
class TypeDocument extends Model
{
    use BelongsToCabinet;

    public const NATURES = ['achat', 'avoir_achat', 'vente', 'avoir_vente'];

    protected $table = 'types_documents';

    protected $attributes = ['actif' => true];

    protected $fillable = ['cabinet_id', 'famille_document_id', 'code', 'libelle', 'nature', 'journal_code', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /** @return BelongsTo<FamilleDocument, $this> */
    public function famille(): BelongsTo
    {
        return $this->belongsTo(FamilleDocument::class, 'famille_document_id');
    }

    /** Journal proposé au traitement : celui du type, sinon celui de sa famille. */
    public function journalPropose(): ?string
    {
        return $this->journal_code ?? $this->famille?->journal_code;
    }
}
