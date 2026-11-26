<?php

namespace App\Domains\Integration\Services;

use App\Domains\Accounting\Actions\EnregistrerEcriture;
use App\Domains\Accounting\Enums\SourceEcriture;
use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Ecriture;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Control\Models\JournalErreur;
use App\Domains\Core\Models\Exercice;
use App\Domains\Integration\Data\IntegrationParDefaut;
use App\Domains\Integration\Models\LigneModeleIntegration;
use App\Domains\Integration\Models\ModeleIntegration;
use App\Domains\Integration\Models\PieceExterne;
use App\Domains\Integration\Models\TiersExterne;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Génération de l'écriture d'une pièce externe à partir de son modèle d'intégration.
 *
 *  - modèle : celui du type indiqué par la pièce, sinon le modèle « par défaut » de la nature
 *    déduite de sa catégorie (facture client → vente, paiement fournisseur → décaissement…) ;
 *  - chaque ligne du modèle porte le montant de son type sur son compte (la ligne TTC sans compte
 *    va au compte du tiers, créé au besoin), au débit ou au crédit (sens inversés pour un avoir ;
 *    « débiteur/créditeur » suit le signe du montant) ; « montant réglé » reprend le montant TTC ;
 *  - un écart d'arrondi jusqu'à 10 millimes passe sur les lignes d'équilibrage ; au-delà, la pièce
 *    est en erreur (montants incohérents) ;
 *  - l'écriture est enregistrée au brouillard (origine « intégration ») ; une erreur est tracée dans
 *    la pièce et dans le suivi des erreurs.
 */
final class GenerationEcritures
{
    public function __construct(private readonly EnregistrerEcriture $enregistrer) {}

    public function generer(PieceExterne $piece, ?int $auteurId = null): PieceExterne
    {
        if ($piece->statut === 'integree') {
            return $piece;
        }
        try {
            $ecriture = $this->ecriture($piece, $auteurId);
            $piece->update(['statut' => 'integree', 'ecriture_id' => $ecriture->id, 'message' => null, 'detection' => null]);
        } catch (ValidationException $e) {
            $this->echec($piece, collect($e->errors())->flatten()->implode(' '));
        } catch (RuntimeException $e) {
            $this->echec($piece, $e->getMessage());
        } catch (Throwable $e) {
            $this->echec($piece, 'Erreur technique : '.$e->getMessage());
        }

        return $piece->refresh();
    }

    /** Modèle d'intégration retenu pour la pièce. */
    public function modele(PieceExterne $piece): ?ModeleIntegration
    {
        $base = ModeleIntegration::withoutGlobalScopes()->where('entreprise_id', $piece->entreprise_id)->where('actif', true)->with(['type', 'lignes']);
        if ($piece->type_modele_code !== null) {
            return (clone $base)->whereHas('type', fn ($q) => $q->where('code', $piece->type_modele_code))->orderByDesc('par_defaut')->first();
        }
        $nature = IntegrationParDefaut::NATURE_PAR_CATEGORIE[$piece->categorie] ?? null;

        return (clone $base)->where('par_defaut', true)->whereHas('type', fn ($q) => $q->where('nature', $nature))->first();
    }

    private function ecriture(PieceExterne $piece, ?int $auteurId): Ecriture
    {
        $modele = $this->modele($piece) ?? throw new RuntimeException($piece->type_modele_code
            ? "Aucun modèle d'intégration actif pour le type « {$piece->type_modele_code} »."
            : 'Aucun modèle par défaut pour les '.mb_strtolower(IntegrationParDefaut::CATEGORIES[$piece->categorie] ?? $piece->categorie).'.');
        $exercice = Exercice::withoutGlobalScopes()->where('entreprise_id', $piece->entreprise_id)
            ->whereDate('date_debut', '<=', $piece->date)->whereDate('date_fin', '>=', $piece->date)->first()
            ?? throw new RuntimeException('Aucun exercice ne couvre la date de la pièce ('.$piece->date->format('d/m/Y').').');
        $tiers = $this->tiersComptable($piece);
        $avoir = $modele->type->estAvoir();

        $lignes = [];
        $total = BigDecimal::zero();   // débit − crédit
        $equilibrage = [];
        foreach ($modele->lignes as $l) {
            if (str_starts_with($l->type_montant, 'equilibrage_')) {
                $equilibrage[$l->type_montant] = $l;

                continue;
            }
            $montant = Montant::de((string) ($piece->montants[$l->type_montant === 'reglement' ? 'ttc' : $l->type_montant] ?? '0'));
            if ($montant->isZero()) {
                continue;
            }
            $ligne = $this->ligne($l, $montant, $avoir, $tiers);
            $lignes[] = $ligne;
            $total = $total->plus(Montant::de($ligne['debit']))->minus(Montant::de($ligne['credit']));
        }
        if ($lignes === []) {
            throw new RuntimeException('La pièce ne porte aucun montant à comptabiliser.');
        }

        // Écart d'arrondi : lignes d'équilibrage ; au-delà de la tolérance, montants incohérents
        if (! $total->isZero()) {
            if ($total->abs()->isGreaterThan(BigDecimal::of(IntegrationParDefaut::TOLERANCE_EQUILIBRAGE))) {
                throw new RuntimeException('Montants incohérents : l’écriture serait déséquilibrée de '.Montant::texte($total).' (vérifiez HT, TVA, taxes et TTC).');
            }
            $type = $total->isPositive() ? 'equilibrage_positif' : 'equilibrage_negatif';
            $l = $equilibrage[$type] ?? null;
            if ($l === null || $l->compte_id === null) {
                throw new RuntimeException('Écart d’arrondi de '.Montant::texte($total).' : paramétrez la ligne « '.IntegrationParDefaut::TYPES_MONTANT[$type].' » du modèle.');
            }
            $lignes[] = ['compte_id' => $l->compte_id, 'tiers_id' => null, 'libelle' => null, 'operation_tresorerie_id' => $l->operation_tresorerie_id]
                + ($total->isPositive() ? ['debit' => '0', 'credit' => Montant::texte($total)] : ['debit' => Montant::texte($total->abs()), 'credit' => '0']);
        }

        $libelle = strtr($modele->libelle_ecriture, [
            '{numero}' => $piece->numero, '{tiers}' => $piece->tiersExterne?->designation() ?? '', '{date}' => $piece->date->format('d/m/Y'),
        ]);

        return $this->enregistrer->executer($exercice, [
            'journal_id' => $modele->journal_id, 'date' => $piece->date->toDateString(),
            'libelle' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $libelle)), 0, 255), 'reference' => mb_substr($piece->numero, 0, 50),
            'lignes' => $lignes,
        ], null, SourceEcriture::Integration, $auteurId);
    }

    /** @return array<string, mixed> */
    private function ligne(LigneModeleIntegration $l, BigDecimal $montant, bool $avoir, ?Tiers $tiers): array
    {
        $compteId = $l->compte_id;
        $tiersId = null;
        if ($compteId === null) {
            if ($l->type_montant !== 'ttc') {
                throw new RuntimeException('Compte non paramétré pour la ligne « '.(IntegrationParDefaut::TYPES_MONTANT[$l->type_montant] ?? $l->type_montant).' » du modèle.');
            }
            $compteId = $tiers->compte_id ?? throw new RuntimeException('Tiers comptable introuvable pour la pièce.');
            $tiersId = $tiers->id;
        } elseif ($tiers !== null && Compte::withoutGlobalScopes()->whereKey($compteId)->value('collectif')) {
            $tiersId = $tiers->id;   // compte collectif du modèle : la ligne porte le tiers
        }

        $debit = match ($l->sens) {
            'debit' => true,
            'credit' => false,
            default => ! $montant->isNegative(),    // débiteur/créditeur : selon le signe
        };
        if ($avoir) {
            $debit = ! $debit;
        }
        $valeur = Montant::texte($montant->abs());

        return [
            'compte_id' => $compteId, 'tiers_id' => $tiersId, 'libelle' => null, 'operation_tresorerie_id' => $l->operation_tresorerie_id,
            'debit' => $debit ? $valeur : '0', 'credit' => $debit ? '0' : $valeur,
        ];
    }

    /** Tiers comptable de la pièce : celui du tiers externe, sinon créé sur le compte collectif 401 / 411. */
    public function tiersComptable(PieceExterne $piece): ?Tiers
    {
        $externe = $piece->tiersExterne;
        if ($externe === null) {
            return null;
        }
        if ($externe->tiers_id !== null && ($t = Tiers::withoutGlobalScopes()->find($externe->tiers_id))) {
            return $t;
        }

        return $this->creerTiers($externe);
    }

    public function creerTiers(TiersExterne $externe): Tiers
    {
        $collectif = $externe->type === 'client' ? '411' : '401';
        $compteId = Compte::withoutGlobalScopes()->where('entreprise_id', $externe->entreprise_id)->where('numero', $collectif)->value('id')
            ?? throw new RuntimeException("Compte collectif {$collectif} absent du plan du dossier.");
        $base = mb_strtoupper(substr((string) preg_replace('/[^A-Za-z0-9]/', '', $externe->identifiant), 0, 16)) ?: 'EXT';
        $code = $base;
        for ($n = 2; Tiers::withoutGlobalScopes()->where('entreprise_id', $externe->entreprise_id)->where('code', $code)->exists(); $n++) {
            $code = $base.'-'.$n;
        }
        $tiers = Tiers::withoutGlobalScopes()->create([
            'cabinet_id' => $externe->cabinet_id, 'entreprise_id' => $externe->entreprise_id, 'type' => $externe->type, 'code' => $code,
            'nom' => mb_substr($externe->designation(), 0, 255), 'matricule_fiscal' => $externe->matricule_fiscal ? mb_substr($externe->matricule_fiscal, 0, 20) : null,
            'compte_id' => $compteId,
        ]);
        $externe->update(['tiers_id' => $tiers->id]);

        return $tiers;
    }

    private function echec(PieceExterne $piece, string $message): void
    {
        $piece->update(['statut' => 'erreur', 'message' => mb_substr($message, 0, 250)]);
        JournalErreur::signaler($piece->cabinet_id, $piece->entreprise_id, 'integration', "Pièce {$piece->numero} : {$message}", 'erreur', [
            'piece_externe_id' => $piece->id, 'lien' => '/generation/verification',
        ]);
    }
}
