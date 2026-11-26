<?php

namespace App\Domains\Documents\Services;

use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Extraction, par règles, des champs d'une facture à partir de son texte :
 * date, numéro, matricules fiscaux, montants HT / TVA / timbre / TTC.
 *
 * Les montants tunisiens s'écrivent « 1 234,567 », « 1.234,567 » ou « 1234.567 ».
 * Chaque champ est indicatif : il pré-remplit la saisie, que le comptable vérifie.
 */
final class AnalyseurPiece
{
    /** Un montant : chiffres groupés par 3 (espace, point ou espace insécable), décimales optionnelles. */
    private const MONTANT = '/-?\d{1,3}(?:[ .\x{00A0}]\d{3})+(?:,\d{1,3})?|-?\d+(?:[.,]\d{1,3})?/u';

    /**
     * @return array{date: ?string, numero: ?string, matricules: list<string>, ht: ?string, tva: ?string, timbre: ?string, ttc: ?string, coherent: bool}
     */
    public function analyser(string $texte): array
    {
        $lignes = array_values(array_filter(array_map('trim', preg_split('/\R/u', $texte) ?: []), fn ($l) => $l !== ''));

        $ht = $this->montant($lignes, '/(total|montant|net)\s+h\.?\s*t\.?\b|total\s+hors\s+taxes?/iu');
        $tva = $this->montant($lignes, '/(total|montant)\s+(de\s+(la\s+)?)?t\.?v\.?a\.?\b|^\s*t\.?v\.?a\.?\b(?!.*(taux|n°|matricule))/iu');
        $timbre = $this->montant($lignes, '/\btimbre\b/iu');
        $ttc = $this->montant($lignes, '/(total|montant)\s+t\.?t\.?c\.?\b|net\s+[àa]\s+payer|total\s+[àa]\s+payer/iu');

        // Montant manquant déduit des autres : TTC = HT + TVA + timbre
        $z = BigDecimal::zero();
        if ($ttc === null && $ht !== null && $tva !== null) {
            $ttc = $ht->plus($tva)->plus($timbre ?? $z);
        } elseif ($ht === null && $ttc !== null && $tva !== null) {
            $ht = $ttc->minus($tva)->minus($timbre ?? $z);
        }
        $coherent = $ht !== null && $tva !== null && $ttc !== null && $ht->plus($tva)->plus($timbre ?? $z)->isEqualTo($ttc);

        return [
            'date' => $this->date($texte),
            'numero' => $this->numero($texte),
            'matricules' => $this->matricules($texte),
            'ht' => $ht ? Montant::texte($ht) : null,
            'tva' => $tva ? Montant::texte($tva) : null,
            'timbre' => $timbre ? Montant::texte($timbre) : null,
            'ttc' => $ttc ? Montant::texte($ttc) : null,
            'coherent' => $coherent,
        ];
    }

    /** Matricule fiscal normalisé pour comparaison : « 1234567A/B/M/000 » → « 1234567ABM000 ». */
    public static function normaliserMatricule(string $mf): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $mf));
    }

    /** @return list<string> */
    private function matricules(string $texte): array
    {
        preg_match_all('/\b(\d{7})\s*([A-Z])\s*[\/\-\s]?\s*([A-Z])\s*[\/\-\s]\s*([A-Z])\s*[\/\-\s]\s*(\d{3})\b/u', strtoupper($texte), $m, PREG_SET_ORDER);

        return array_values(array_unique(array_map(fn ($x) => "{$x[1]}{$x[2]}/{$x[3]}/{$x[4]}/{$x[5]}", $m)));
    }

    private function date(string $texte): ?string
    {
        $candidats = [];
        if (preg_match('/date[^\n\d]{0,25}(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})/iu', $texte, $m)) {
            $candidats[] = $m;
        }
        if (preg_match_all('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})\b/u', $texte, $tous, PREG_SET_ORDER)) {
            array_push($candidats, ...$tous);
        }
        foreach ($candidats as $c) {
            $annee = strlen($c[3]) === 2 ? 2000 + (int) $c[3] : (int) $c[3];
            if ($annee >= 2000 && $annee <= 2100 && checkdate((int) $c[2], (int) $c[1], $annee)) {
                return sprintf('%04d-%02d-%02d', $annee, (int) $c[2], (int) $c[1]);
            }
        }

        return null;
    }

    private function numero(string $texte): ?string
    {
        if (preg_match('/\b(?:facture|avoir|invoice)\s*(?:n[°o.]?|num[ée]ro)\s*[:#]?\s*([A-Z0-9][A-Z0-9\-\/_.]{1,29})/iu', $texte, $m)
            || preg_match('/\bn[°o]\s*(?:de\s+)?(?:facture|pi[èe]ce)\s*[:#]?\s*([A-Z0-9][A-Z0-9\-\/_.]{1,29})/iu', $texte, $m)) {
            return rtrim($m[1], '.');
        }

        return null;
    }

    /**
     * Dernier montant de la dernière ligne qui porte le libellé (les totaux sont en bas de facture).
     *
     * @param  list<string>  $lignes
     */
    private function montant(array $lignes, string $libelle): ?BigDecimal
    {
        foreach (array_reverse($lignes) as $ligne) {
            if (! preg_match($libelle, $ligne, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            // Montants placés après le libellé (on ignore « 19 % » et les taux)
            $suite = (string) preg_replace('/\d+(?:[.,]\d+)?\s*%/u', ' ', substr($ligne, $m[0][1] + strlen($m[0][0])));
            preg_match_all(self::MONTANT, $suite, $nombres);
            $nombres = $nombres[0];
            if ($nombres === []) {
                continue;
            }
            if (($valeur = self::nombre((string) end($nombres))) !== null) {
                return $valeur;
            }
        }

        return null;
    }

    /** « 1 234,567 » / « 1.234,567 » / « 1234.567 » / « 1234,5 » → BigDecimal. */
    public static function nombre(string $brut): ?BigDecimal
    {
        $n = (string) preg_replace('/[\s\x{00A0}]/u', '', $brut);
        if (preg_match('/^(-?)(\d{1,3}(?:\.\d{3})+),(\d{1,3})$/', $n, $m)) {          // 1.234,567
            $n = $m[1].str_replace('.', '', $m[2]).'.'.$m[3];
        } elseif (preg_match('/^(-?)(\d{1,3}(?:\.\d{3})+)$/', $n, $m) && ! preg_match('/^-?\d+\.\d{3}$/', $n)) { // 1.234.567
            $n = $m[1].str_replace('.', '', $m[2]);
        } else {
            $n = str_replace(',', '.', $n);                                           // 1234,567 / 1234.567
        }
        try {
            return BigDecimal::of($n)->toScale(Montant::DECIMALES);
        } catch (MathException) {
            return null;
        }
    }
}
