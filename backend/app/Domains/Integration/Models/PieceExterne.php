<?php

namespace App\Domains\Integration\Models;

use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pièce reçue d'une source externe (facture ou paiement), à vérifier puis intégrer en comptabilité.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property string $source fichier | api
 * @property string $categorie facture_client | facture_fournisseur | paiement_client | paiement_fournisseur
 * @property string|null $type_modele_code
 * @property string $numero
 * @property Carbon $date
 * @property int|null $tiers_externe_id
 * @property string $devise
 * @property array<string, string> $montants
 * @property string $total_ttc
 * @property string $total_paiement
 * @property string $statut a_integrer | integree | erreur | ignoree
 * @property string|null $message
 * @property string|null $detection
 * @property int|null $ecriture_id
 * @property string $empreinte
 * @property-read TiersExterne|null $tiersExterne
 * @property-read Ecriture|null $ecriture
 */
class PieceExterne extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'pieces_externes';

    protected $attributes = ['statut' => 'a_integrer', 'devise' => 'TND', 'total_paiement' => 0];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'source', 'categorie', 'type_modele_code', 'numero', 'date', 'tiers_externe_id', 'devise',
        'montants', 'total_ttc', 'total_paiement', 'statut', 'message', 'detection', 'ecriture_id', 'empreinte',
    ];

    protected function casts(): array
    {
        return ['date' => 'date', 'montants' => 'array', 'total_ttc' => 'decimal:3', 'total_paiement' => 'decimal:3'];
    }

    /** @return BelongsTo<TiersExterne, $this> */
    public function tiersExterne(): BelongsTo
    {
        return $this->belongsTo(TiersExterne::class);
    }

    /** @return BelongsTo<Ecriture, $this> */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
