<?php

namespace App\Domains\Payroll\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use App\Domains\Payroll\Enums\FormuleRubrique;
use App\Domains\Payroll\Enums\SensRubrique;
use Illuminate\Database\Eloquent\Model;

/**
 * Rubrique du bulletin : montant = formule(Nombre, Base, Taux), puis contribution
 * (+1 / −1 / 0) à chacun des cinq cumuls.
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property int $ordre
 * @property string $type
 * @property string|null $memo
 * @property SensRubrique $sens
 * @property FormuleRubrique $formule
 * @property string|null $nombre
 * @property string|null $base
 * @property string|null $taux
 * @property int $c_brut
 * @property int $c_cot_sal
 * @property int $c_cot_pat
 * @property int $c_imposable
 * @property int $c_net
 * @property bool $imprimable
 * @property bool $actif
 */
class RubriquePaie extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    /** Cumuls du bulletin, dans l'ordre d'affichage. */
    public const CUMULS = ['brut', 'cot_sal', 'cot_pat', 'imposable', 'net'];

    public const TYPES = ['brut', 'non_soumis', 'cotisation', 'impot', 'sous_total'];

    protected $table = 'rubriques_paie';

    protected $attributes = ['c_brut' => 0, 'c_cot_sal' => 0, 'c_cot_pat' => 0, 'c_imposable' => 0, 'c_net' => 0, 'imprimable' => true, 'actif' => true, 'ordre' => 100];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'code', 'libelle', 'ordre', 'type', 'memo', 'sens', 'formule', 'nombre', 'base', 'taux',
        'c_brut', 'c_cot_sal', 'c_cot_pat', 'c_imposable', 'c_net', 'imprimable', 'actif',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer', 'sens' => SensRubrique::class, 'formule' => FormuleRubrique::class,
            'c_brut' => 'integer', 'c_cot_sal' => 'integer', 'c_cot_pat' => 'integer', 'c_imposable' => 'integer', 'c_net' => 'integer',
            'imprimable' => 'boolean', 'actif' => 'boolean',
        ];
    }

    /** Contribution de la rubrique à un cumul (+1, −1 ou 0). */
    public function contribution(string $cumul): int
    {
        return (int) $this->getAttribute('c_'.$cumul);
    }
}
