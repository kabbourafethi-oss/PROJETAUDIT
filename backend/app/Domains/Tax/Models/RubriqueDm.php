<?php

namespace App\Domains\Tax\Models;

use App\Domains\Core\Concerns\BelongsToCabinet;
use App\Domains\Core\Concerns\BelongsToDossier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Rubrique de la déclaration mensuelle (ligne du formulaire DM).
 *
 * @property int $id
 * @property int $entreprise_id
 * @property string $code
 * @property string $libelle
 * @property string $section retenue | tva | taxe
 * @property string|null $code_rapport
 * @property int $ordre
 * @property string $type_montant compte | paie | fixe
 * @property string $type_assiette fixe | retenue_taux | paie | aucune
 * @property list<string>|null $comptes
 * @property string $sens credit | debit
 * @property int $signe
 * @property string|null $taux
 * @property string|null $taux_taxe_code
 * @property string|null $source_paie
 * @property bool $par_defaut
 * @property string|null $code_de code de nature de la déclaration employeur (A121…)
 * @property Carbon|null $effet_fin
 * @property bool $actif
 */
class RubriqueDm extends Model
{
    use BelongsToCabinet, BelongsToDossier;

    public const SECTIONS = ['retenue' => 'Retenues à la source', 'tva' => 'TVA', 'taxe' => 'Autres taxes'];

    protected $table = 'rubriques_dm';

    protected $attributes = ['sens' => 'credit', 'signe' => 1, 'par_defaut' => false, 'actif' => true, 'ordre' => 100];

    protected $fillable = [
        'cabinet_id', 'entreprise_id', 'code', 'libelle', 'section', 'code_rapport', 'ordre', 'type_montant', 'type_assiette',
        'comptes', 'sens', 'signe', 'taux', 'taux_taxe_code', 'source_paie', 'par_defaut', 'code_de', 'effet_fin', 'actif',
    ];

    protected function casts(): array
    {
        return [
            'comptes' => 'array', 'ordre' => 'integer', 'signe' => 'integer', 'taux' => 'decimal:4',
            'par_defaut' => 'boolean', 'effet_fin' => 'date', 'actif' => 'boolean',
        ];
    }

    /** Vrai si le numéro de compte relève de la rubrique (numéro exact ou préfixe). */
    public function couvre(string $numero): bool
    {
        foreach ($this->comptes ?? [] as $c) {
            if ($c !== '' && str_starts_with($numero, (string) $c)) {
                return true;
            }
        }

        return false;
    }
}
