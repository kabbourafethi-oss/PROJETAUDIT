<?php

namespace App\Domains\Documents\Services;

use App\Domains\Accounting\Models\Compte;
use App\Domains\Accounting\Models\Journal;
use App\Domains\Accounting\Models\Tiers;
use App\Domains\Documents\Models\Document;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Proposition d'écriture pour le traitement d'un document, à partir des champs lus :
 *
 *  - facture d'achat : charge HT (dernier compte de charge utilisé avec ce tiers, sinon 607) et timbre
 *    au débit, TVA déductible (43662) au débit, fournisseur au crédit pour le TTC ;
 *  - facture de vente : client au débit (TTC), produit HT (dernier compte utilisé, sinon 707),
 *    TVA collectée (43667) et timbre (437) au crédit ;
 *  - avoirs : sens inversés.
 *
 * Les autres types (banque, caisse, OD…) n'ont pas de proposition : seuls le journal, la date et
 * la référence sont pré-remplis. Les comptes absents du plan du dossier sont laissés vides.
 */
final class PropositionEcriture
{
    /**
     * @return array{journal_id: ?int, date: ?string, reference: ?string, libelle: string, lignes: list<array<string, mixed>>, avertissements: list<string>}
     */
    public function pour(Document $document): array
    {
        $document->loadMissing('type.famille');
        $type = $document->type;
        $donnees = $document->donnees_ocr ?? [];
        $entrepriseId = $document->entreprise_id;
        $avertissements = [];

        $journalCode = $type?->journalPropose();
        $journalId = $journalCode ? Journal::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('code', $journalCode)->value('id') : null;
        $tiers = isset($donnees['tiers_id']) ? Tiers::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->find($donnees['tiers_id']) : null;
        $libelle = trim(($type->libelle ?? 'Pièce').' '.($donnees['numero'] ?? '').($tiers ? ' — '.$tiers->nom : ''));

        $proposition = [
            'journal_id' => $journalId, 'date' => $document->date_piece?->toDateString() ?? ($donnees['date'] ?? null),
            'reference' => $donnees['numero'] ?? $document->numero, 'libelle' => mb_substr($libelle, 0, 255), 'lignes' => [],
            'avertissements' => [],
        ];

        $nature = $type?->nature;
        if ($nature === null) {
            return $proposition;
        }
        if (! isset($donnees['ttc'])) {
            $proposition['avertissements'] = ['Montants non lus : saisissez l’écriture à partir du document.'];

            return $proposition;
        }

        $ttc = Montant::de((string) $donnees['ttc']);
        $tva = Montant::de((string) ($donnees['tva'] ?? '0'));
        $timbre = Montant::de((string) ($donnees['timbre'] ?? '0'));
        // Écriture toujours équilibrée : le HT est déduit du TTC (TTC − TVA − timbre)
        $ht = $ttc->minus($tva)->minus($timbre);
        if (! ($donnees['coherent'] ?? false)) {
            $avertissements[] = 'Les montants lus ne sont pas cohérents (HT + TVA + timbre ≠ TTC) : vérifiez-les.';
        }
        if ($tiers === null) {
            $avertissements[] = 'Tiers non reconnu : choisissez-le dans la saisie.';
        }

        $achat = in_array($nature, ['achat', 'avoir_achat'], true);
        $compteTiers = $tiers->compte_id ?? $this->compte($entrepriseId, $achat ? '401' : '411');
        $contrepartie = $this->dernierCompte($entrepriseId, $tiers?->id, $achat ? '6' : '7') ?? $this->compte($entrepriseId, $achat ? '607' : '707');

        // Chaque ligne : [compte, montant, au débit pour une facture ?]
        $elements = $achat
            ? [[$contrepartie, $ht->plus($timbre), true], [$this->compte($entrepriseId, '43662'), $tva, true], [$compteTiers, $ttc, false]]
            : [[$compteTiers, $ttc, true], [$contrepartie, $ht, false], [$this->compte($entrepriseId, '43667'), $tva, false], [$this->compte($entrepriseId, '437'), $timbre, false]];
        $avoir = str_starts_with($nature, 'avoir_');

        foreach ($elements as [$compteId, $montant, $auDebit]) {
            if ($montant->isZero()) {
                continue;
            }
            $debit = $auDebit !== $avoir;
            $estTiers = $compteId === $compteTiers;
            $proposition['lignes'][] = [
                'compte_id' => $compteId, 'tiers_id' => $estTiers ? $tiers?->id : null, 'libelle' => $proposition['libelle'],
                'debit' => $debit ? Montant::texte($montant) : '0.000', 'credit' => $debit ? '0.000' : Montant::texte($montant),
            ];
        }
        $proposition['avertissements'] = $avertissements;

        return $proposition;
    }

    private function compte(int $entrepriseId, string $numero): ?int
    {
        return Compte::withoutGlobalScopes()->where('entreprise_id', $entrepriseId)->where('numero', $numero)->value('id');
    }

    /** Dernier compte de la classe donnée mouvementé dans une écriture du tiers. */
    private function dernierCompte(int $entrepriseId, ?int $tiersId, string $classe): ?int
    {
        if ($tiersId === null) {
            return null;
        }
        $id = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('plan_comptable as c', 'c.id', '=', 'l.compte_id')
            ->where('e.entreprise_id', $entrepriseId)
            ->whereIn('l.ecriture_id', DB::table('lignes_ecriture')->select('ecriture_id')->where('tiers_id', $tiersId))
            ->where('c.numero', 'like', $classe.'%')
            ->orderByDesc('e.date')->orderByDesc('l.id')
            ->value('l.compte_id');

        return $id === null ? null : (int) $id;
    }
}
