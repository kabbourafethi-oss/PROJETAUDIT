<?php

namespace App\Domains\Tax\Actions;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Payroll\Models\IntegrationPaieLigne;
use App\Domains\Tax\Models\DeclarationMensuelle;
use App\Domains\Tax\Models\ParametresDm;
use App\Domains\Tax\Models\RubriqueDm;
use App\Domains\Tax\Services\CalculDm;
use App\Domains\Tax\Services\LignesDm;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie de la déclaration mensuelle :
 *  calculer (brouillon) → clôturer (figée) ou ignorer ; rouvrir tant qu'elle n'est pas intégrée
 *  et que le mois suivant n'est pas clôturé ; rectificative (nouvelle version) d'un mois clôturé ;
 *  intégration comptable de la dernière version clôturée.
 */
final class GererDeclarationMensuelle
{
    public function __construct(
        private readonly CalculDm $calcul,
        private readonly LignesDm $lignesDm,
        private readonly EnregistrerEcriture $enregistrer,
    ) {}

    /** Dernière version de la DM d'un mois (null : non saisie). */
    public function derniere(int $entrepriseId, int $annee, int $mois): ?DeclarationMensuelle
    {
        return DeclarationMensuelle::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)
            ->where('annee', $annee)->where('mois', $mois)->orderByDesc('version')->first();
    }

    public function calculer(Entreprise $e, int $annee, int $mois): DeclarationMensuelle
    {
        $d = $this->derniere($e->id, $annee, $mois);
        if ($d?->estFigee()) {
            throw ValidationException::withMessages(['mois' => "La DM de {$this->periode($annee, $mois)} est {$d->statut} : créez une déclaration rectificative pour la modifier."]);
        }
        $d ??= DeclarationMensuelle::withoutGlobalScopes()->create(['cabinet_id' => $e->cabinet_id, 'entreprise_id' => $e->id, 'annee' => $annee, 'mois' => $mois]);

        return $this->calcul->recalculer($d);
    }

    /** Clôture : les mois précédents de l'année doivent être clôturés ou ignorés (règle Kompta). */
    public function cloturer(DeclarationMensuelle $d): DeclarationMensuelle
    {
        $this->exigerBrouillon($d);
        for ($m = 1; $m < $d->mois; $m++) {
            $statut = $this->derniere($d->entreprise_id, $d->annee, $m)?->statut;
            if (! in_array($statut, ['cloturee', 'ignoree'], true)) {
                throw ValidationException::withMessages(['mois' => "Clôturez ou ignorez d'abord la DM de {$this->periode($d->annee, $m)}."]);
            }
        }
        $d = $this->calcul->recalculer($d);
        if ($d->lignes_non_affectees > 0) {
            throw ValidationException::withMessages(['mois' => "{$d->lignes_non_affectees} ligne(s) d'écriture du mois ne sont rattachées à aucune rubrique : affectez-les dans le Suivi DM."]);
        }
        $d->update(['statut' => 'cloturee', 'cloturee_le' => now()]);

        return $d;
    }

    public function ignorer(Entreprise $e, int $annee, int $mois): DeclarationMensuelle
    {
        $d = $this->derniere($e->id, $annee, $mois)
            ?? DeclarationMensuelle::withoutGlobalScopes()->create(['cabinet_id' => $e->cabinet_id, 'entreprise_id' => $e->id, 'annee' => $annee, 'mois' => $mois]);
        $this->exigerBrouillon($d);
        $d->update(['statut' => 'ignoree']);

        return $d;
    }

    /** Rouvre la dernière version tant qu'elle n'est pas intégrée et que le mois suivant n'est pas clôturé. */
    public function rouvrir(DeclarationMensuelle $d): DeclarationMensuelle
    {
        if ($d->ecriture_id !== null) {
            throw ValidationException::withMessages(['mois' => 'Cette DM est intégrée en comptabilité : supprimez ou contrepassez l’écriture, ou établissez une rectificative.']);
        }
        $suivant = Carbon::create($d->annee, $d->mois, 1)->addMonth();
        if ($this->derniere($d->entreprise_id, $suivant->year, $suivant->month)?->statut === 'cloturee') {
            throw ValidationException::withMessages(['mois' => "La DM de {$this->periode($suivant->year, $suivant->month)} est clôturée : établissez plutôt une rectificative."]);
        }
        // Rouverture : la protection du modèle ne vise que les déclarations figées, on passe par la base
        DeclarationMensuelle::withoutGlobalScopes()->whereKey($d->id)->update(['statut' => 'brouillon', 'cloturee_le' => null]);

        return $d->refresh();
    }

    public function rectifier(DeclarationMensuelle $d): DeclarationMensuelle
    {
        if ($d->statut !== 'cloturee') {
            throw ValidationException::withMessages(['mois' => 'Seule une DM clôturée peut faire l’objet d’une rectificative.']);
        }
        $nouvelle = DeclarationMensuelle::withoutGlobalScopes()->create([
            'cabinet_id' => $d->cabinet_id, 'entreprise_id' => $d->entreprise_id, 'annee' => $d->annee, 'mois' => $d->mois,
            'type' => 'rectificative', 'version' => $d->version + 1,
        ]);
        // Les saisies manuelles sont reprises de la version précédente
        foreach ($d->lignes()->where('saisie', true)->get() as $l) {
            $nouvelle->lignes()->create($l->only('rubrique_dm_id', 'ordre', 'code', 'libelle', 'section', 'code_rapport', 'assiette', 'taux', 'montant', 'saisie'));
        }

        return $this->calcul->recalculer($nouvelle);
    }

    /**
     * Écriture de liquidation de la DM : chaque compte de dette fiscale est soldé du montant déclaré,
     * la TVA déductible et le crédit antérieur sont imputés, le reste est payé par le compte de paiement.
     */
    public function integrer(DeclarationMensuelle $d, ?int $auteurId): Ecriture
    {
        if ($d->statut !== 'cloturee') {
            throw ValidationException::withMessages(['mois' => 'Clôturez la DM avant de l’intégrer en comptabilité.']);
        }
        $derniere = $this->derniere($d->entreprise_id, $d->annee, $d->mois);
        if ($derniere?->id !== $d->id) {
            throw ValidationException::withMessages(['mois' => 'Seule la dernière version de la DM s’intègre.']);
        }
        $precedente = DeclarationMensuelle::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->where('annee', $d->annee)->where('mois', $d->mois)
            ->where('version', '<', $d->version)->whereNotNull('ecriture_id')->with('ecriture')->get()
            ->first(fn (DeclarationMensuelle $p) => $p->ecriture?->estValidee());
        if ($precedente) {
            throw ValidationException::withMessages(['mois' => 'Une version précédente est intégrée et validée : contrepassez son écriture avant d’intégrer la rectificative.']);
        }

        $p = ParametresDm::withoutGlobalScopes()->firstOrNew(['entreprise_id' => $d->entreprise_id]);
        $mouvements = $this->mouvements($d, $p);

        $comptes = Compte::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->whereIn('numero', array_map('strval', array_keys($mouvements)))->get()->keyBy('numero');
        $manquants = array_diff(array_map('strval', array_keys($mouvements)), $comptes->keys()->map(fn ($k) => (string) $k)->all());
        if ($manquants !== []) {
            throw ValidationException::withMessages(['modele' => 'Comptes absents du plan du dossier : '.implode(', ', $manquants).'.']);
        }

        $date = Carbon::create($d->annee, $d->mois, 1)->addMonth();
        $date->day(min($p->jour_echeance, $date->daysInMonth));
        $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)
            ->whereDate('date_debut', '<=', $date->toDateString())->whereDate('date_fin', '>=', $date->toDateString())->first()
            ?? Exercice::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)
                ->whereDate('date_debut', '<=', Carbon::create($d->annee, $d->mois, 1)->toDateString())->whereDate('date_fin', '>=', Carbon::create($d->annee, $d->mois, 1)->toDateString())->first()
            ?? throw ValidationException::withMessages(['mois' => 'Aucun exercice ne couvre la date de paiement de la DM.']);
        if ($date->gt($exercice->date_fin)) {
            $date = $exercice->date_fin->copy();
        }
        $journal = Journal::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->where('code', $p->journal_code)->first()
            ?? throw ValidationException::withMessages(['modele' => "Journal {$p->journal_code} introuvable dans le dossier."]);

        ksort($mouvements, SORT_STRING);
        $lignes = [];
        foreach ($mouvements as $numero => $solde) {
            if ($solde->isZero()) {
                continue;
            }
            $lignes[] = [
                'compte_id' => $comptes->get((string) $numero)?->id,
                'libelle' => "DM {$this->periode($d->annee, $d->mois)}",
                'debit' => $solde->isPositive() ? Montant::texte($solde) : '0',
                'credit' => $solde->isNegative() ? Montant::texte($solde->negated()) : '0',
            ];
        }
        if (count($lignes) < 2) {
            throw ValidationException::withMessages(['mois' => 'Rien à intégrer : la DM est nulle.']);
        }

        return DB::transaction(function () use ($d, $exercice, $journal, $date, $lignes, $auteurId) {
            $existante = $d->ecriture_id ? Ecriture::withoutGlobalScopes()->find($d->ecriture_id) : null;
            if ($existante?->estValidee()) {
                throw ValidationException::withMessages(['mois' => 'L’écriture de cette DM est déjà validée.']);
            }
            $ecriture = $this->enregistrer->executer($exercice, [
                'journal_id' => $journal->id, 'date' => $date->toDateString(), 'libelle' => "Déclaration mensuelle {$this->periode($d->annee, $d->mois)}",
                'reference' => sprintf('DM-%04d-%02d%s', $d->annee, $d->mois, $d->version ? '-R'.$d->version : ''), 'lignes' => $lignes,
            ], $existante, SourceEcriture::Integration, $auteurId);
            $d->update(['ecriture_id' => $ecriture->id]);

            return $ecriture;
        });
    }

    /**
     * Mouvements par compte (débit − crédit) de l'écriture de liquidation.
     *
     * @return array<string, BigDecimal>
     */
    public function mouvements(DeclarationMensuelle $d, ParametresDm $p): array
    {
        $rubriques = RubriqueDm::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->get()->keyBy('id');
        $lignes = $this->lignesDm->pour($d->entreprise_id, $d->annee, $d->mois, $rubriques->where('actif', true)->values());
        $paie = IntegrationPaieLigne::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->get()->keyBy('source');
        $m = [];
        $ajouter = function (string $compte, BigDecimal $v) use (&$m) {
            $m[$compte] = ($m[$compte] ?? BigDecimal::zero())->plus($v);
        };

        // Comptes : on solde exactement les mouvements déclarés (crédit − débit des lignes affectées)
        foreach ($lignes as $l) {
            if ($l->rubrique_id !== null && ! $l->exclue) {
                $ajouter((string) $l->compte, Montant::de((string) $l->credit)->minus(Montant::de((string) $l->debit)));
            }
        }
        foreach ($d->lignes as $l) {
            $r = $rubriques->get($l->rubrique_dm_id);
            $montant = Montant::de($l->montant);
            if ($r === null || $montant->isZero() || $r->type_montant === 'compte') {
                continue;
            }
            $compte = $r->type_montant === 'paie' ? $paie->get((string) $r->source_paie)?->compte_credit : ($r->comptes[0] ?? null);
            if ($compte === null) {
                throw ValidationException::withMessages(['modele' => "Aucun compte pour la rubrique {$r->code} : renseignez ses comptes (ou le modèle d'intégration paie)."]);
            }
            $ajouter((string) $compte, $r->section === 'tva' ? $montant->multipliedBy($r->signe) : $montant);
        }

        // Crédit de TVA : antérieur imputé (crédit), nouveau report (débit)
        $credit = Montant::de($d->credit_tva_reporte)->minus(Montant::de($d->credit_tva_anterieur));
        if (! $credit->isZero()) {
            $ajouter($p->compte_credit_tva, $credit);
        }
        $ajouter($p->compte_paiement, Montant::de($d->total_a_payer)->negated());

        return $m;
    }

    private function exigerBrouillon(DeclarationMensuelle $d): void
    {
        if ($d->estFigee()) {
            throw ValidationException::withMessages(['mois' => "La DM de {$this->periode($d->annee, $d->mois)} est déjà {$d->statut}."]);
        }
    }

    private function periode(int $annee, int $mois): string
    {
        return sprintf('%02d/%04d', $mois, $annee);
    }
}
