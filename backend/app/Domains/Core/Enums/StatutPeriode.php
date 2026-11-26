<?php

namespace App\Domains\Core\Enums;

enum StatutPeriode: string
{
    case Ouverte = 'ouverte';
    case Verrouillee = 'verrouillee';
    case Cloturee = 'cloturee';
}
