<?php

namespace App\Domains\Control\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Models\Entreprise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Erreur ou alerte d'un traitement automatique (import, lecture OCR, intégration…).
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int|null $entreprise_id
 * @property string $origine
 * @property string $type_message erreur | alerte | info
 * @property string $message
 * @property array<string, mixed>|null $contexte
 * @property string $statut nouveau | traite
 * @property int|null $traite_par
 * @property Carbon|null $traite_le
 * @property Carbon|null $created_at
 * @property-read Entreprise|null $entreprise
 */
class JournalErreur extends Model
{
    use BelongsToCabinet;

    public const ORIGINES = [
        'import_ecritures' => 'Import des écritures',
        'ocr' => 'Lecture OCR',
        'integration' => 'Intégration externe',
        'releve' => 'Relevé bancaire',
        'paie' => 'Paie',
    ];

    protected $table = 'journal_erreurs';

    protected $attributes = ['statut' => 'nouveau'];

    protected $fillable = ['cabinet_id', 'entreprise_id', 'origine', 'type_message', 'message', 'contexte', 'statut', 'traite_par', 'traite_le'];

    protected function casts(): array
    {
        return ['contexte' => 'array', 'traite_le' => 'datetime'];
    }

    /** @return BelongsTo<Entreprise, $this> */
    public function entreprise(): BelongsTo
    {
        return $this->belongsTo(Entreprise::class);
    }

    /**
     * Enregistre une erreur (les traitements automatiques n'ont pas d'utilisateur connecté :
     * le cabinet est toujours explicite).
     *
     * @param  array<string, mixed>  $contexte
     */
    public static function signaler(int $cabinetId, ?int $entrepriseId, string $origine, string $message, string $type = 'erreur', array $contexte = []): self
    {
        return self::withoutGlobalScopes()->create([
            'cabinet_id' => $cabinetId, 'entreprise_id' => $entrepriseId, 'origine' => $origine, 'type_message' => $type,
            'message' => mb_substr($message, 0, 500), 'contexte' => $contexte ?: null,
        ]);
    }
}
