<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Actions\InitialiserPaie;
use App\Domains\Payroll\Enums\FormuleRubrique;
use App\Domains\Payroll\Enums\TypeOperande;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Services\ValidateurOperande;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Paramétrage paie du dossier : mode de calcul de l'IRPP, taux AT et TFP…,
 * listes de référence pour les écrans, installation du paramétrage par défaut.
 */
class ParametresPaieController
{
    public function __construct(private readonly ComptableContext $contexte) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->parametres()]);
    }

    public function update(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');

        $d = $request->validate([
            'mode_irpp' => ['required', Rule::in(['mensuel', 'ajuste'])],
            'mois_reference' => ['required', 'integer', 'min:1', 'max:12'],
            'taux_accident_travail' => ['required', 'numeric', 'min:0', 'max:10'],
            'taux_tfp' => ['required', 'numeric', 'min:0', 'max:5'],
            'regime_defaut' => ['required', 'string', 'max:20'],
            'heures_mensuelles' => ['required', 'numeric', 'min:1', 'max:400'],
        ]);

        $p = $this->parametres();
        $p->update($d);

        return response()->json(['data' => $p->refresh()]);
    }

    /** Installe (ou complète) le paramétrage par défaut : opérandes, rubriques, modèles de bulletin. */
    public function initialiser(Request $request, InitialiserPaie $action): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $reappliquer = $request->boolean('reappliquer');

        return response()->json(['data' => $action->executer($this->contexte->entreprise(), $reappliquer)]);
    }

    /** Listes de valeurs pour les écrans (formules, types d'opérandes, sources…). */
    public function references(): JsonResponse
    {
        return response()->json(['data' => [
            'formules' => array_map(fn (FormuleRubrique $f) => ['valeur' => $f->value, 'libelle' => $f->libelle(), 'termes' => $f->termes()], FormuleRubrique::cases()),
            'types_operande' => array_map(fn (TypeOperande $t) => ['valeur' => $t->value, 'libelle' => $t->libelle()], TypeOperande::cases()),
            'champs_salarie' => ValidateurOperande::CHAMPS_SALARIE,
            'parametres' => ValidateurOperande::PARAMETRES,
            'cumuls' => ValidateurOperande::CUMULS,
        ]]);
    }

    private function parametres(): ParametresPaie
    {
        $e = $this->contexte->entreprise();

        return ParametresPaie::withoutGlobalScopes()->firstOrCreate(['entreprise_id' => $e->id], ['cabinet_id' => $e->cabinet_id]);
    }
}
