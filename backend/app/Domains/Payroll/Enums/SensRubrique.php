<?php

namespace App\Domains\Payroll\Enums;

/** Sens d'une rubrique sur le bulletin. */
enum SensRubrique: string
{
    case Gain = 'gain';           // colonne « Gains »
    case Retenue = 'retenue';     // colonne « Retenues »
    case Patronal = 'patronal';   // charge patronale (hors net, affichée à part)
    case Info = 'info';           // sous-total ou information, sans effet sur les colonnes
}
