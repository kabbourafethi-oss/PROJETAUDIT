<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Payroll\Enums\TypeOperande;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Valide et normalise la définition d'un opérande selon son type (voir TypeOperande).
 * Les références à d'autres opérandes ne sont pas vérifiées ici : un opérande inconnu est
 * signalé au calcul, avec le chemin de la formule (un paramétrage peut se construire par étapes).
 */
final class ValidateurOperande
{
    public const CHAMPS_SALARIE = ['salaire_base', 'taux_horaire', 'heures_mensuelles', 'chef_famille', 'enfants_charge', 'enfants_etudiants', 'enfants_handicapes', 'anciennete_mois'];

    public const PARAMETRES = ['mode_irpp_ajuste', 'mois_reference', 'mois', 'mois_restants', 'taux_accident_travail', 'taux_tfp'];

    public const CUMULS = ['brut', 'cot_sal', 'cot_pat', 'imposable', 'net'];

    private const TERME = ['required', 'string', 'max:40', 'regex:/^(-?\d+([.,]\d+)?|[A-Za-z][A-Za-z0-9_]*)$/'];

    private const NOMBRE = ['required', 'string', 'regex:/^-?\d+([.,]\d+)?$/'];

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    public function valider(TypeOperande $type, array $definition): array
    {
        $regles = match ($type) {
            TypeOperande::Constante => ['valeur' => self::NOMBRE],
            TypeOperande::Salarie => ['champ' => ['required', Rule::in(self::CHAMPS_SALARIE)]],
            TypeOperande::Saisie => ['defaut' => ['nullable', 'string', 'regex:/^-?\d+([.,]\d+)?$/']],
            TypeOperande::Parametre => ['cle' => ['required', Rule::in(self::PARAMETRES)]],
            TypeOperande::TauxSocial => ['code' => ['required', 'string', 'max:20'], 'part' => ['required', Rule::in(['salarial', 'patronal'])]],
            TypeOperande::Cumul => [
                'portee' => ['required', Rule::in(['courant', 'annuel'])],
                'source' => ['required', 'string', function (string $attr, mixed $v, \Closure $fail) {
                    if (! in_array($v, self::CUMULS, true) && ! preg_match('/^R:[A-Za-z0-9_]{1,20}$/i', (string) $v)) {
                        $fail('Source attendue : un cumul (brut, cot_sal, cot_pat, imposable, net) ou « R:CODE » pour une rubrique.');
                    }
                }],
            ],
            TypeOperande::Calcul => [
                'lignes' => ['required', 'array', 'min:1', 'max:30'],
                'lignes.*.op' => ['required', Rule::in(['+', '-', '*', '/'])],
                'lignes.*.valeur' => self::TERME,
                'arrondi' => ['nullable', Rule::in(['0', '1', '2', '3', '4', '5', '6', 0, 1, 2, 3, 4, 5, 6, 'sup'])],
            ],
            TypeOperande::Test => [
                'conditions' => ['required', 'array', 'min:1', 'max:10'],
                'conditions.*.gauche' => self::TERME,
                'conditions.*.comparateur' => ['required', Rule::in(['<', '<=', '=', '>=', '>', '<>'])],
                'conditions.*.droite' => self::TERME,
                'conditions.*.lien' => ['nullable', Rule::in(['ET', 'OU'])],
                'alors' => self::TERME,
                'sinon' => self::TERME,
            ],
            TypeOperande::Tranche => [
                'base' => self::TERME,
                'mode' => ['required', Rule::in(['progressif', 'valeur'])],
                'lignes' => ['required', 'array', 'min:1', 'max:30'],
                'lignes.*.de' => self::NOMBRE,
                'lignes.*.a' => ['nullable', 'string', 'regex:/^\d+([.,]\d+)?$/'],
                'lignes.*.taux' => self::NOMBRE,
            ],
        };

        $prefixees = [];
        foreach ($regles as $cle => $r) {
            $prefixees["definition.{$cle}"] = $r;
        }

        $valide = Validator::make(['definition' => $definition], $prefixees)->validate()['definition'] ?? [];

        if ($type === TypeOperande::Tranche) {
            $this->verifierTranches($valide['lignes']);
        }

        return $valide;
    }

    /** @param list<array<string, mixed>> $lignes */
    private function verifierTranches(array $lignes): void
    {
        $num = fn (mixed $v) => BigDecimal::of(str_replace(',', '.', (string) $v));
        foreach ($lignes as $i => $l) {
            if (isset($l['a']) && $l['a'] !== '' && $num($l['a'])->isLessThanOrEqualTo($num($l['de']))) {
                throw ValidationException::withMessages(["definition.lignes.$i.a" => 'La borne haute doit dépasser la borne basse.']);
            }
        }
    }
}
