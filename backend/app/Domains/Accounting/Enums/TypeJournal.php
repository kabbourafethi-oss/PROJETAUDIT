<?php

namespace App\Domains\Accounting\Enums;

enum TypeJournal: string
{
    case Achat = 'achat';
    case Vente = 'vente';
    case Banque = 'banque';
    case Caisse = 'caisse';
    case OperationsDiverses = 'od';
    case ANouveaux = 'a_nouveaux';
    case Paie = 'paie';

    /** Les journaux de trésorerie exigent un compte de contrepartie. */
    public function exigeContrepartie(): bool
    {
        return in_array($this, [self::Banque, self::Caisse], true);
    }
}
