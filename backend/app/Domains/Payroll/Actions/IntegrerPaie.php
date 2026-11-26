<?php

namespace App\Domains\Payroll\Actions;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\IntegrationPaie;
use App\Domains\Payroll\Models\IntegrationPaieLigne;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Intégration comptable d'un mois de paie : une écriture au brouillard dans le journal de paie,
 * datée du dernier jour du mois, à partir des bulletins VALIDÉS et du modèle d'intégration.
 *
 * Chaque rubrique (et le net à payer) est portée au débit et/ou au crédit des comptes du modèle ;
 * les mouvements sont regroupés par compte et par sens. Relancer l'intégration remplace
 * l'écriture tant qu'elle est au brouillard ; validée, elle doit d'abord être contrepassée.
 */
final class IntegrerPaie
{
    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    /** @return array{ecriture: ?Ecriture, apercu: list<array{compte: string, libelle: string, debit: string, credit: string}>, bulletins: int} */
    public function executer(Entreprise $entreprise, int $annee, int $mois, ?int $auteurId, bool $simuler = false): array
    {
        $date = Carbon::create($annee, $mois, 1)->endOfMonth()->startOfDay();
        $bulletins = BulletinPaie::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)
            ->where('annee', $annee)->where('mois', $mois)->where('statut', 'valide')->get();
        if ($bulletins->isEmpty()) {
            throw ValidationException::withMessages(['mois' => "Aucun bulletin validé en {$mois}/{$annee}."]);
        }

        // Totaux du mois par source (code de rubrique, ou NET)
        $totaux = [IntegrationPaieLigne::NET => BigDecimal::zero()];
        foreach ($bulletins as $b) {
            $totaux[IntegrationPaieLigne::NET] = $totaux[IntegrationPaieLigne::NET]->plus(Montant::de($b->net));
            foreach ($b->lignes()->get() as $l) {
                if ($l->sens !== 'info') {
                    $totaux[$l->code] = ($totaux[$l->code] ?? BigDecimal::zero())->plus(Montant::de($l->montant));
                }
            }
        }

        $modele = IntegrationPaieLigne::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->get()->keyBy('source');
        $manquantes = array_values(array_filter(array_keys($totaux), fn ($s) => ! $modele->has($s) && ! $totaux[$s]->isZero()));
        if ($manquantes !== []) {
            throw ValidationException::withMessages(['modele' => 'Rubriques sans compte dans le modèle d’intégration : '.implode(', ', $manquantes).'.']);
        }

        // Mouvements par compte : débit − crédit
        $mouvements = [];
        foreach ($totaux as $source => $montant) {
            $l = $modele->get($source);
            if ($l === null || $montant->isZero()) {
                continue;
            }
            if ($l->compte_debit) {
                $mouvements[$l->compte_debit] = ($mouvements[$l->compte_debit] ?? BigDecimal::zero())->plus($montant);
            }
            if ($l->compte_credit) {
                $mouvements[$l->compte_credit] = ($mouvements[$l->compte_credit] ?? BigDecimal::zero())->minus($montant);
            }
        }

        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->whereIn('numero', array_keys($mouvements))->get()->keyBy('numero');
        $inconnus = array_diff(array_map('strval', array_keys($mouvements)), $comptes->keys()->map(fn ($k) => (string) $k)->all());
        if ($inconnus !== []) {
            throw ValidationException::withMessages(['modele' => 'Comptes absents du plan du dossier : '.implode(', ', $inconnus).'.']);
        }

        ksort($mouvements, SORT_STRING);
        $lignes = [];
        $apercu = [];
        foreach ($mouvements as $numero => $solde) {
            if ($solde->isZero()) {
                continue;
            }
            $compte = $comptes->get((string) $numero);
            $debit = $solde->isPositive() ? Montant::texte($solde) : '0.000';
            $credit = $solde->isNegative() ? Montant::texte($solde->negated()) : '0.000';
            $lignes[] = ['compte_id' => $compte?->id, 'libelle' => "Paie {$this->periode($annee, $mois)}", 'debit' => $debit, 'credit' => $credit];
            $apercu[] = ['compte' => (string) $numero, 'libelle' => (string) $compte?->libelle, 'debit' => $debit, 'credit' => $credit];
        }

        if ($simuler) {
            return ['ecriture' => null, 'apercu' => $apercu, 'bulletins' => $bulletins->count()];
        }

        $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)
            ->whereDate('date_debut', '<=', $date->toDateString())->whereDate('date_fin', '>=', $date->toDateString())->first()
            ?? throw ValidationException::withMessages(['mois' => "Aucun exercice ne couvre le {$date->format('d/m/Y')}."]);
        $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', 'paie')->where('actif', true)->orderBy('code')->first()
            ?? throw ValidationException::withMessages(['journal' => 'Aucun journal de paie actif dans ce dossier.']);

        $ecriture = DB::transaction(function () use ($entreprise, $annee, $mois, $exercice, $journal, $date, $lignes, $auteurId) {
            $suivi = IntegrationPaie::withoutGlobalScopes()->firstOrNew(['entreprise_id' => $entreprise->id, 'annee' => $annee, 'mois' => $mois], ['cabinet_id' => $entreprise->cabinet_id]);
            $existante = $suivi->ecriture_id ? Ecriture::withoutGlobalScopes()->find($suivi->ecriture_id) : null;
            if ($existante?->estValidee()) {
                throw ValidationException::withMessages(['mois' => "La paie de {$mois}/{$annee} est déjà intégrée et validée (pièce {$existante->numero_piece}) : contrepassez-la avant de réintégrer."]);
            }

            $ecriture = $this->enregistrer->executer($exercice, [
                'journal_id' => $journal->id,
                'date' => $date->toDateString(),
                'libelle' => "Paie {$this->periode($annee, $mois)}",
                'reference' => sprintf('PAIE-%04d-%02d', $annee, $mois),
                'lignes' => $lignes,
            ], $existante, SourceEcriture::Paie, $auteurId);

            $suivi->ecriture_id = $ecriture->id;
            $suivi->save();

            return $ecriture;
        });

        return ['ecriture' => $ecriture, 'apercu' => $apercu, 'bulletins' => $bulletins->count()];
    }

    private function periode(int $annee, int $mois): string
    {
        return sprintf('%02d/%04d', $mois, $annee);
    }
}
