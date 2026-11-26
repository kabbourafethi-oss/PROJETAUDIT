<?php

namespace App\Domains\Accounting\Enums;

enum TypeTaxe: string
{
    case Tva = 'tva';
    case Fodec = 'fodec';
    case DroitConsommation = 'droit_consommation';
    case TimbreFiscal = 'timbre_fiscal';
    case RetenueSource = 'retenue_source';

    /** Le timbre fiscal est un montant fixe, les autres sont des pourcentages. */
    public function estMontantFixe(): bool
    {
        return $this === self::TimbreFiscal;
    }
}
