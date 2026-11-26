<?php

namespace App\Domains\Payroll\Actions;

use App\Domains\Payroll\Models\BulletinPaie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valide des bulletins (brouillard → validé, irréversible).
 *
 * Les cumuls annuels (IRPP ajusté) lisent les bulletins validés : un mois ne peut être validé
 * que si les mois précédents de l'année, quand ils existent, le sont déjà.
 */
final class ValiderBulletins
{
    /** @param list<int> $ids */
    public function executer(int $entrepriseId, array $ids): int
    {
        return DB::transaction(function () use ($entrepriseId, $ids) {
            $bulletins = BulletinPaie::withoutGlobalScopes()
                ->where('entreprise_id', $entrepriseId)->whereIn('id', $ids)->where('statut', 'brouillard')
                ->with('salarie:id,nom,prenom')
                ->orderBy('annee')->orderBy('mois')
                ->lockForUpdate()->get();

            foreach ($bulletins as $b) {
                $anterieurNonValide = BulletinPaie::withoutGlobalScopes()
                    ->where('salarie_id', $b->salarie_id)->where('annee', $b->annee)->where('mois', '<', $b->mois)
                    ->where('statut', 'brouillard')->whereNotIn('id', $bulletins->pluck('id'))
                    ->exists();
                if ($anterieurNonValide) {
                    throw ValidationException::withMessages(['ids' => "Validez d'abord les mois précédents de {$b->salarie?->nomComplet()} ({$b->annee})."]);
                }
                $b->update(['statut' => 'valide', 'valide_le' => now()]);
            }

            return $bulletins->count();
        });
    }
}
