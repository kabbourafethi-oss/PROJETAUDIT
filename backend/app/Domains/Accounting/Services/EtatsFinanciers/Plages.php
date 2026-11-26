<?php

namespace App\Domains\Accounting\Services\EtatsFinanciers;

use InvalidArgumentException;

/**
 * Mini-langage des plages de comptes d'une rubrique d'état financier.
 *
 *   « 22:23, -282, -292, 41(D), 419(C) »
 *
 * - éléments séparés par des virgules ;
 * - « 22 » = tous les comptes commençant par 22 ; « 22:23 » = de 22 à 23 inclus (par préfixe) ;
 * - « - » en tête : la plage est soustraite ;
 * - suffixe « (D) » : seuls les comptes à solde débiteur ; « (C) » : à solde créditeur.
 */
final class Plages
{
    /**
     * @return list<array{de: string, a: string, signe: int, filtre: ?string}>
     */
    public static function analyser(?string $texte): array
    {
        $plages = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $texte)), fn ($t) => $t !== '') as $element) {
            if (! preg_match('/^(-)?\s*(\d{1,10})(?:\s*:\s*(\d{1,10}))?\s*(?:\((D|C)\))?$/i', $element, $m)) {
                throw new InvalidArgumentException("Plage de comptes invalide : « {$element} ». Exemples : 22, 22:23, -282, 41(D).");
            }
            $plages[] = [
                'de' => $m[2],
                'a' => ($m[3] ?? '') !== '' ? $m[3] : $m[2],
                'signe' => $m[1] === '-' ? -1 : 1,
                'filtre' => isset($m[4]) ? strtoupper($m[4]) : null,
            ];
        }

        return $plages;
    }

    /**
     * Le numéro de compte tombe-t-il dans la plage (comparaison par préfixe) ?
     *
     * @param  array{de: string, a: string, signe: int, filtre: ?string}  $plage
     */
    public static function contient(array $plage, string $numero): bool
    {
        $long = max(strlen($plage['de']), strlen($plage['a']));
        $prefixe = substr($numero, 0, $long);

        return strcmp($prefixe, str_pad($plage['de'], $long, '0')) >= 0
            && strcmp($prefixe, str_pad($plage['a'], $long, '9')) <= 0
            && strlen($numero) >= min(strlen($plage['de']), strlen($plage['a']));
    }

    /**
     * Formule de total : « AC1+AC2-AC3 » → [[+1, 'AC1'], [+1, 'AC2'], [-1, 'AC3']].
     *
     * @return list<array{0: int, 1: string}>
     */
    public static function formule(?string $texte): array
    {
        $texte = str_replace(' ', '', (string) $texte);
        if ($texte === '' || ! preg_match('/^[+-]?[A-Za-z0-9_]+([+-][A-Za-z0-9_]+)*$/', $texte)) {
            throw new InvalidArgumentException("Formule invalide : « {$texte} ». Exemple : AC1+AC2-AC3.");
        }
        preg_match_all('/([+-]?)([A-Za-z0-9_]+)/', $texte, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [$x[1] === '-' ? -1 : 1, strtoupper($x[2])], $m);
    }
}
