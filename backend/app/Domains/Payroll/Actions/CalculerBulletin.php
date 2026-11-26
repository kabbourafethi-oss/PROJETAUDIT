<?php

namespace App\Domains\Payroll\Actions;

use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\Salarie;
use App\Domains\Payroll\Services\ElementsAutomatiques;
use App\Domains\Payroll\Services\ErreurPaie;
use App\Domains\Payroll\Services\MoteurPaie;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calcule (ou recalcule) le bulletin d'un salarié pour un mois, au brouillard.
 * Un bulletin validé n'est jamais recalculé.
 */
final class CalculerBulletin
{
    public function __construct(
        private readonly MoteurPaie $moteur,
        private readonly ElementsAutomatiques $automatiques,
    ) {}

    /**
     * @param  array<string, string|int|float|null>|null  $elements  éléments variables ; null = garder ceux du brouillard existant
     */
    public function executer(Salarie $salarie, int $annee, int $mois, ?array $elements = null, ?int $auteurId = null): BulletinPaie
    {
        $existant = BulletinPaie::withoutGlobalScopes()->where('salarie_id', $salarie->id)->where('annee', $annee)->where('mois', $mois)->first();
        if ($existant?->estValide()) {
            throw ValidationException::withMessages(['bulletin' => "Le bulletin de {$salarie->nomComplet()} pour {$mois}/{$annee} est validé : il ne peut plus être recalculé."]);
        }

        $debutMois = Carbon::create($annee, $mois, 1);
        if ($salarie->date_embauche->gt($debutMois->copy()->endOfMonth())) {
            throw ValidationException::withMessages(['bulletin' => "{$salarie->nomComplet()} n'est pas encore embauché(e) en {$mois}/{$annee}."]);
        }
        if ($salarie->date_sortie !== null && $salarie->date_sortie->lt($debutMois)) {
            throw ValidationException::withMessages(['bulletin' => "{$salarie->nomComplet()} a quitté l'entreprise avant {$mois}/{$annee}."]);
        }

        $elements = array_filter($elements ?? ($existant->elements ?? []), fn ($v) => $v !== null && $v !== '');
        // Pointage et absences non payées du mois : valeurs par défaut, remplacées par une saisie explicite
        $automatiques = $this->automatiques->pour($salarie, $annee, $mois);

        try {
            $r = $this->moteur->calculer($salarie, $annee, $mois, array_merge($automatiques, array_change_key_case($elements, CASE_UPPER)));
        } catch (ErreurPaie $e) {
            throw ValidationException::withMessages(['parametrage' => $e->getMessage()]);
        }

        return DB::transaction(function () use ($salarie, $annee, $mois, $elements, $r, $existant, $auteurId) {
            $donnees = [
                'elements' => $elements,
                'brut' => $r['cumuls']['brut'],
                'cot_sal' => $r['cumuls']['cot_sal'],
                'cot_pat' => $r['cumuls']['cot_pat'],
                'imposable' => $r['cumuls']['imposable'],
                'net' => $r['cumuls']['net'],
                'montants' => $r['montants'],
                'trace' => $r['trace'],
            ];

            if ($existant) {
                $existant->update($donnees);
                $existant->lignes()->delete();
                $bulletin = $existant;
            } else {
                $bulletin = BulletinPaie::withoutGlobalScopes()->create($donnees + [
                    'cabinet_id' => $salarie->cabinet_id, 'entreprise_id' => $salarie->entreprise_id, 'salarie_id' => $salarie->id,
                    'annee' => $annee, 'mois' => $mois, 'statut' => 'brouillard', 'created_by' => $auteurId,
                ]);
            }

            $bulletin->lignes()->createMany($r['lignes']);

            return $bulletin->load('lignes');
        });
    }
}
