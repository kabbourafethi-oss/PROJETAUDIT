<?php

namespace App\Domains\Core\Actions;

use App\Domains\Core\Enums\StatutExercice;
use App\Domains\Core\Enums\StatutPeriode;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\Periode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crée un exercice, ses périodes mensuelles, et le chaîne à l'exercice précédent.
 */
final class CreerExercice
{
    /** Durée maximale d'un exercice (premier exercice allongé). ⚠ à confirmer par un expert-comptable. */
    public const DUREE_MAX_MOIS = 24;

    /**
     * @throws ValidationException
     */
    public function executer(Entreprise $entreprise, string $code, Carbon $debut, Carbon $fin): Exercice
    {
        $debut = $debut->copy()->startOfDay();
        $fin = $fin->copy()->startOfDay();

        if ($fin->lte($debut)) {
            throw ValidationException::withMessages(['date_fin' => 'La date de fin doit être postérieure à la date de début.']);
        }
        if ($debut->copy()->addMonthsNoOverflow(self::DUREE_MAX_MOIS)->lte($fin)) {
            throw ValidationException::withMessages(['date_fin' => 'Un exercice ne peut pas dépasser '.self::DUREE_MAX_MOIS.' mois.']);
        }

        $exercices = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id);

        if ((clone $exercices)->where('code', $code)->exists()) {
            throw ValidationException::withMessages(['code' => "L'exercice {$code} existe déjà pour cette entreprise."]);
        }
        $chevauchement = (clone $exercices)
            ->whereDate('date_debut', '<=', $fin->toDateString())
            ->whereDate('date_fin', '>=', $debut->toDateString())
            ->exists();
        if ($chevauchement) {
            throw ValidationException::withMessages(['date_debut' => 'Les dates chevauchent un exercice existant.']);
        }

        $precedent = (clone $exercices)->whereDate('date_fin', $debut->copy()->subDay()->toDateString())->first();

        return DB::transaction(function () use ($entreprise, $code, $debut, $fin, $precedent) {
            $exercice = Exercice::withoutGlobalScopes()->create([
                'cabinet_id' => $entreprise->cabinet_id,
                'entreprise_id' => $entreprise->id,
                'code' => $code,
                'date_debut' => $debut,
                'date_fin' => $fin,
                'statut' => StatutExercice::Ouvert,
                'exercice_precedent_id' => $precedent?->id,
            ]);

            $this->creerPeriodes($exercice, $debut, $fin);

            return $exercice;
        });
    }

    /** Découpe l'exercice en périodes mensuelles (la première et la dernière peuvent être partielles). */
    private function creerPeriodes(Exercice $exercice, Carbon $debut, Carbon $fin): void
    {
        $numero = 1;
        $curseur = $debut->copy();

        while ($curseur->lte($fin)) {
            $finPeriode = $curseur->copy()->endOfMonth()->startOfDay();
            if ($finPeriode->gt($fin)) {
                $finPeriode = $fin->copy();
            }

            Periode::withoutGlobalScopes()->create([
                'cabinet_id' => $exercice->cabinet_id,
                'exercice_id' => $exercice->id,
                'numero' => $numero++,
                'date_debut' => $curseur,
                'date_fin' => $finPeriode,
                'statut' => StatutPeriode::Ouverte,
            ]);

            $curseur = $finPeriode->copy()->addDay();
        }
    }
}
