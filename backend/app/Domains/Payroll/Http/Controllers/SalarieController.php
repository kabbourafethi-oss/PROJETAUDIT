<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Http\Controllers\ReferentielController;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\Salarie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Salariés du dossier (Gestion des salariés).
 *
 * @extends ReferentielController<Salarie>
 */
class SalarieController extends ReferentielController
{
    protected string $droitEcriture = 'ecrire-dossier';

    protected bool $parDossier = true;

    protected array $recherche = ['matricule', 'nom', 'prenom', 'cin'];

    protected array $tris = ['matricule', 'nom', 'date_embauche'];

    protected array $filtres = ['actif', 'departement', 'type_contrat', 'regime'];

    protected array $relations = ['modeleBulletin:id,code,libelle'];

    protected function modele(): string
    {
        return Salarie::class;
    }

    protected function regles(Request $request, ?Model $existant): array
    {
        $entreprise = $this->contexte->entreprise()->id;

        return [
            'matricule' => ['required', 'string', 'max:20', $this->unique('salaries', 'matricule', $existant)],
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],
            'cin' => ['nullable', 'string', 'regex:/^\d{8}$/'],
            'date_naissance' => ['nullable', 'date', 'before:today'],
            'matricule_cnss' => ['nullable', 'string', 'max:20'],
            'date_embauche' => ['required', 'date'],
            'date_sortie' => ['nullable', 'date', 'after_or_equal:date_embauche'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'fonction' => ['nullable', 'string', 'max:255'],
            'departement' => ['nullable', 'string', 'max:255'],
            'type_contrat' => ['nullable', 'string', 'max:30'],
            'convention_id' => ['nullable', 'integer', Rule::exists('conventions_collectives', 'id')->where('cabinet_id', $this->cabinetId())],
            'categorie' => ['nullable', 'string', 'max:20'],
            'echelon' => ['nullable', 'string', 'max:20'],
            'regime' => ['required', 'string', 'max:20'],
            'type_paie' => ['required', Rule::in(['mensuelle', 'horaire'])],
            'salaire_base' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'taux_horaire' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'heures_mensuelles' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'chef_famille' => ['boolean'],
            'enfants_charge' => ['integer', 'min:0', 'max:20'],
            'enfants_etudiants' => ['integer', 'min:0', 'max:20'],
            'enfants_handicapes' => ['integer', 'min:0', 'max:20'],
            'modele_bulletin_id' => ['nullable', 'integer', Rule::exists('modeles_bulletin', 'id')->where('entreprise_id', $entreprise)],
            'rib' => ['nullable', 'string', 'regex:/^\d{20}$/'],
            'banque' => ['nullable', 'string', 'max:255'],
            'mode_paiement' => ['nullable', Rule::in(['virement', 'cheque', 'especes'])],
            'actif' => ['boolean'],
        ];
    }

    protected function filtrerIndex(Builder $query, Request $request): void
    {
        // Salariés présents sur un mois donné (calcul de paie)
        if ($request->filled('present_le')) {
            $fin = (string) $request->string('present_le');
            $query->whereDate('date_embauche', '<=', $fin)
                ->where(fn (Builder $q) => $q->whereNull('date_sortie')->orWhereDate('date_sortie', '>=', substr($fin, 0, 8).'01'));
        }
    }

    protected function suppressionInterdite(Model $modele): ?string
    {
        return BulletinPaie::where('salarie_id', $modele->getKey())->exists()
            ? 'Ce salarié a des bulletins : renseignez plutôt sa date de sortie.'
            : null;
    }
}
