<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Enums\TypeOperande;
use App\Domains\Payroll\Models\OperandePaie;
use App\Domains\Payroll\Models\RubriquePaie;
use App\Domains\Payroll\Services\ValidateurOperande;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Opérandes de paie du dossier (Gestion Opérandes). Plusieurs versions d'un même code peuvent
 * coexister si leurs périodes d'effet diffèrent (ex. un barème par loi de finances).
 *
 * @extends ReferentielController<OperandePaie>
 */
class OperandePaieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $tris = ['code', 'libelle', 'type'];

    protected array $filtres = ['type', 'memo'];

    protected function modele(): string
    {
        return OperandePaie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'code' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9_]{0,39}$/',
                Rule::unique('operandes_paie', 'code')->where('entreprise_id', $entreprise)
                    ->where(fn ($q) => $request->filled('effet_debut') ? $q->whereDate('effet_debut', $request->input('effet_debut')) : $q->whereNull('effet_debut'))
                    ->ignore($existant?->getKey())],
            'libelle' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(TypeOperande::class)],
            'memo' => ['nullable', 'string', 'max:20'],
            'definition' => ['required', 'array'],
            'effet_debut' => ['nullable', 'date'],
            'effet_fin' => ['nullable', 'date', 'after_or_equal:effet_debut'],
        ];
    }

    protected function preparer(array $donnees, ?Model $existant): array
    {
        $donnees['code'] = strtoupper($donnees['code']);
        $donnees['definition'] = app(ValidateurOperande::class)->valider(TypeOperande::from($donnees['type']), $donnees['definition']);

        return $donnees;
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        /** @var OperandePaie $modele */
        $code = $modele->code;
        $versions = OperandePaie::where('entreprise_id', $modele->entreprise_id)->where('code', $code)->count();
        if ($versions > 1) {
            return null; // une autre version prend le relais
        }

        $parRubrique = RubriquePaie::where('entreprise_id', $modele->entreprise_id)
            ->where(fn ($q) => $q->where('nombre', $code)->orWhere('base', $code)->orWhere('taux', $code))
            ->value('code');
        if ($parRubrique) {
            return "Cet opérande est utilisé par la rubrique {$parRubrique}.";
        }

        $parOperande = OperandePaie::where('entreprise_id', $modele->entreprise_id)->whereKeyNot($modele->id)->get()
            ->first(fn (OperandePaie $o) => preg_match('/"'.preg_quote($code, '/').'"/i', (string) json_encode($o->definition)) === 1);

        return $parOperande ? "Cet opérande est utilisé par l'opérande {$parOperande->code}." : null;
    }

    protected function transformer(Model $modele): array
    {
        /** @var OperandePaie $modele */
        return $modele->toArray() + ['type_libelle' => $modele->type->libelle()];
    }
}
