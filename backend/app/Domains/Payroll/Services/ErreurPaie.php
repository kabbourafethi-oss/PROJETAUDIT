<?php

namespace App\Domains\Payroll\Services;

use RuntimeException;

/** Erreur de paramétrage détectée au calcul (opérande inconnu, formule circulaire, taux absent…). */
final class ErreurPaie extends RuntimeException {}
