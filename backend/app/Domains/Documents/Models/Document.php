<?php

namespace App\Domains\Documents\Models;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use App\Domains\Core\Models\User;
use App\Domains\Documents\Enums\StatutDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Document comptable d'un dossier : fichier déposé, statut, lecture OCR, écritures justifiées.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property int|null $type_document_id
 * @property string $numero
 * @property int $annee
 * @property int $mois
 * @property string $nom_fichier
 * @property string $chemin
 * @property string $mime
 * @property int $taille
 * @property string $empreinte
 * @property Carbon|null $date_piece
 * @property string|null $description
 * @property StatutDocument $statut
 * @property string|null $motif_rejet
 * @property string $statut_ocr non_analyse | en_cours | termine | echec
 * @property string|null $moteur_ocr
 * @property string|null $texte_ocr
 * @property array<string, mixed>|null $donnees_ocr
 * @property string|null $message_ocr
 * @property int|null $envoye_par
 * @property Carbon|null $envoye_le
 * @property-read TypeDocument|null $type
 * @property-read User|null $expediteur
 */
class Document extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'documents';

    protected $attributes = ['statut' => 'envoye', 'statut_ocr' => 'non_analyse'];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'type_document_id', 'numero', 'annee', 'mois', 'nom_fichier', 'chemin', 'mime', 'taille', 'empreinte',
        'date_piece', 'description', 'statut', 'motif_rejet', 'statut_ocr', 'moteur_ocr', 'texte_ocr', 'donnees_ocr', 'message_ocr',
        'envoye_par', 'envoye_le',
    ];

    protected $hidden = ['chemin', 'texte_ocr'];

    protected function casts(): array
    {
        return [
            'annee' => 'integer', 'mois' => 'integer', 'taille' => 'integer', 'date_piece' => 'date',
            'statut' => StatutDocument::class, 'donnees_ocr' => 'array', 'envoye_le' => 'datetime',
        ];
    }

    /** @return BelongsTo<TypeDocument, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TypeDocument::class, 'type_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function expediteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'envoye_par');
    }

    /** @return HasMany<Ecriture, $this> */
    public function ecritures(): HasMany
    {
        return $this->hasMany(Ecriture::class, 'document_id');
    }
}
