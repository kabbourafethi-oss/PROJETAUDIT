<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Enums\FormuleRubrique;
use App\Domains\Payroll\Enums\SensRubrique;
use App\Domains\Payroll\Models\RubriquePaie;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Rubriques de paie du dossier (Gestion Rubriques).
 *
 * @extends ReferentielController<RubriquePaie>
 */
class RubriquePaieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $tris = ['ordre', 'code', 'libelle'];

    protected array $filtres = ['type', 'sens', 'memo', 'actif'];

    protected function modele(): string
    {
        return RubriquePaie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $terme = ['nullable', 'string', 'max:40', 'regex:/^(-?\d+([.,]\d+)?|[A-Za-z][A-Za-z0-9_]*)$/'];
        $contribution = ['required', 'integer', Rule::in([-1, 0, 1])];

        return [
            'code' => ['required', 'string', 'regex:/^[A-Z0-9_]{1,20}$/', $this->unique('rubriques_paie', 'code', $existant)],
            'libelle' => ['required', 'string', 'max:255'],
            'ordre' => ['required', 'integer', 'min:0', 'max:9999'],
            'type' => ['required', Rule::in(RubriquePaie::TYPES)],
            'memo' => ['nullable', 'string', 'max:20'],
            'sens' => ['required', Rule::enum(SensRubrique::class)],
            'formule' => ['required', Rule::enum(FormuleRubrique::class)],
            'nombre' => $terme,
            'base' => $terme,
            'taux' => $terme,
            'c_brut' => $contribution,
            'c_cot_sal' => $contribution,
            'c_cot_pat' => $contribution,
            'c_imposable' => $contribution,
            'c_net' => $contribution,
            'imprimable' => ['boolean'],
            'actif' => ['boolean'],
        ];
    }

    /** Chaque terme utilisé par la formule doit être renseigné. */
    protected function preparer(array $donnees, ?Model $existant): array
    {
        $formule = FormuleRubrique::from($donnees['formule']);
        $erreurs = [];
        foreach (['nombre', 'base', 'taux'] as $terme) {
            $donnees[$terme] ??= null;
            $utilise = in_array($terme, $formule->termes(), true);
            if ($utilise && empty($donnees[$terme])) {
                $erreurs[$terme] = "La formule « {$formule->libelle()} » utilise ce terme.";
            }
            if (! $utilise) {
                $donnees[$terme] = null;
            } elseif (! preg_match('/^-?\d/', (string) $donnees[$terme])) {
                $donnees[$terme] = strtoupper((string) $donnees[$terme]);
            }
        }
        if ($erreurs !== []) {
            throw ValidationException::withMessages($erreurs);
        }

        return $donnees;
    }

    protected function transformer(Model $modele): array
    {
        /** @var RubriquePaie $modele */
        return $modele->toArray() + ['formule_libelle' => $modele->formule->libelle()];
    }
}
