<?php

namespace App\Domains\Accounting\Actions;

use App\Domains\Accounting\Enums\StatutEcriture;
use App\Domains\Accounting\Models\Ecriture;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Passe des écritures du brouillard à l'état validé (irréversible).
 */
final class ValiderEcritures
{
    /**
     * @param  list<int>  $ids
     * @return int nombre d'écritures validées
     */
    public function executer(int $entrepriseId, array $ids, int $validateurId): int
    {
        return DB::transaction(function () use ($entrepriseId, $ids, $validateurId) {
            $ecritures = Ecriture::query()
                ->where('entreprise_id', $entrepriseId)
                ->whereIn('id', $ids)
                ->where('statut', StatutEcriture::Brouillard->value)
                ->lockForUpdate()
                ->with('journal:id,code,provisoire')
                ->get();

            // Journal provisoire : écritures de simulation, jamais validées.
            $provisoires = $ecritures->filter(fn (Ecriture $e) => $e->journal->provisoire);
            if ($provisoires->isNotEmpty()) {
                $codes = $provisoires->map(fn (Ecriture $e) => $e->journal->code)->unique()->implode(', ');
                throw ValidationException::withMessages(['ids' => "Les écritures du journal provisoire {$codes} ne peuvent pas être validées."]);
            }

            foreach ($ecritures as $e) {
                $e->update([
                    'statut' => StatutEcriture::Validee,
                    'validated_by' => $validateurId,
                    'validated_at' => now(),
                ]);
            }

            return $ecritures->count();
        });
    }
}
