<?php

namespace App\Domains\Accounting\Enums;

/**
 * Montant calculé pour une ligne de modèle d'écriture à partir du TTC saisi.
 */
enum FormuleModele: string
{
    case Ttc = 'ttc';          // montant TTC saisi
    case Net = 'net';          // TTC - retenue à la source (net à payer)
    case Ht = 'ht';            // hors taxes
    case Tva = 'tva';          // TVA sur (HT + FODEC)
    case Fodec = 'fodec';      // FODEC sur HT
    case Timbre = 'timbre';    // droit de timbre (montant fixe)
    case Rs = 'rs';            // retenue à la source sur TTC
    case Prorata = 'prorata';  // montant saisi × coefficient (modèle enregistré depuis une pièce)
}
