<?php

namespace App\Domains\Core\Http\Requests;

use App\Domains\Core\Enums\RegimeFiscal;
use App\Domains\Core\Enums\StatutEntreprise;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\User;
use App\Domains\Core\Support\Formats;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création (avec premier exercice) et modification d'une entreprise.
 */
class EntrepriseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('gerer-cabinet') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $cabinet = $user->cabinet_id;
        /** @var Entreprise|null $entreprise */
        $entreprise = $this->route('entreprise');
        $creation = $entreprise === null;

        $dansCabinet = fn (string $table) => Rule::exists($table, 'id')->where('cabinet_id', $cabinet);

        return [
            'code' => ['required', 'string', 'max:20', Rule::unique('entreprises', 'code')->where('cabinet_id', $cabinet)->ignore($entreprise?->id)],
            'raison_sociale' => ['required', 'string', 'max:255'],
            'nom_commercial' => ['nullable', 'string', 'max:255'],
            'matricule_fiscal' => ['nullable', 'string', 'regex:'.Formats::MATRICULE_FISCAL],
            'rne' => ['nullable', 'string', 'max:30'],
            'forme_juridique_id' => ['nullable', 'integer', $dansCabinet('formes_juridiques')],
            'activite_id' => ['nullable', 'integer', $dansCabinet('activites')],
            'devise_id' => ['nullable', 'integer', $dansCabinet('devises')],
            'regime_fiscal' => ['required', Rule::enum(RegimeFiscal::class)],
            'assujetti_tva' => ['boolean'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'date_creation' => ['nullable', 'date', 'before_or_equal:today'],
            'capital' => ['nullable', 'decimal:0,3', 'min:0'],
            'responsable_id' => ['nullable', 'integer', $dansCabinet('users')],
            'statut' => [$creation ? 'prohibited' : 'sometimes', Rule::enum(StatutEntreprise::class)],
            'couleur' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'collaborateurs' => ['sometimes', 'array'],
            'collaborateurs.*' => ['integer', $dansCabinet('users')],

            // Premier exercice (création uniquement)
            'exercice' => [$creation ? 'required' : 'prohibited', 'array'],
            'exercice.code' => [$creation ? 'required' : 'prohibited', 'string', 'max:20'],
            'exercice.date_debut' => [$creation ? 'required' : 'prohibited', 'date'],
            'exercice.date_fin' => [$creation ? 'required' : 'prohibited', 'date', 'after:exercice.date_debut'],
            'appliquer_modeles' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'matricule_fiscal.regex' => 'Format attendu : 1234567/A/M/000.',
            'code.unique' => 'Ce code dossier est déjà utilisé.',
        ];
    }

    /** @return array<string, mixed> */
    public function attributsEntreprise(): array
    {
        return collect($this->validated())->except(['exercice', 'appliquer_modeles', 'collaborateurs'])->all();
    }
}
