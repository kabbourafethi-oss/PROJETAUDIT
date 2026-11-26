<?php

namespace App\Domains\Accounting\Enums;

enum SensCompte: string
{
    case Debit = 'debit';
    case Credit = 'credit';
}
