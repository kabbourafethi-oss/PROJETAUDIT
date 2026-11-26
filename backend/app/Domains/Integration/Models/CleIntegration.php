<?php

namespace App\Domains\Integration\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Clé d'accès à l'API d'intégration d'un dossier. Le jeton n'est montré qu'à la création :
 * seule son empreinte SHA-256 est conservée.
 *
 * @property int $id
 * @property int $cabinet_id
 * @property int $entreprise_id
 * @property string $nom
 * @property string $prefixe
 * @property string $empreinte
 * @property Carbon|null $derniere_utilisation_le
 * @property Carbon|null $revoquee_le
 * @property int|null $cree_par
 */
class CleIntegration extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    protected $table = 'cles_integration';

    protected $fillable = ['cabinet_id', 'entreprise_id', 'nom', 'prefixe', 'empreinte', 'derniere_utilisation_le', 'revoquee_le', 'cree_par'];

    protected $hidden = ['empreinte'];

    protected function casts(): array
    {
        return ['derniere_utilisation_le' => 'datetime', 'revoquee_le' => 'datetime'];
    }

    /**
     * Crée une clé et renvoie le jeton en clair (à transmettre une seule fois).
     *
     * @return array{0: self, 1: string}
     */
    public static function generer(int $cabinetId, int $entrepriseId, string $nom, ?int $auteurId): array
    {
        $jeton = 'cpi_'.Str::random(40);
        $cle = self::withoutGlobalScopes()->create([
            'cabinet_id' => $cabinetId, 'entreprise_id' => $entrepriseId, 'nom' => $nom,
            'prefixe' => substr($jeton, 0, 10), 'empreinte' => hash('sha256', $jeton), 'cree_par' => $auteurId,
        ]);

        return [$cle, $jeton];
    }
}
