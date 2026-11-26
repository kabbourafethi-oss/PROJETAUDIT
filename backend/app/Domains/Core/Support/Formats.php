<?php

namespace App\Domains\Core\Support;

/**
 * Formats d'identifiants tunisiens (expressions régulières de validation).
 */
final class Formats
{
    /**
     * Matricule fiscal : 7 chiffres, lettre-clé facultative, code TVA, catégorie, établissement.
     * Exemples acceptés : 1234567/A/M/000 et 1234567X/A/M/000.
     */
    public const MATRICULE_FISCAL = '/^\d{7}[A-Z]?\/[A-Z]\/[A-Z]\/\d{3}$/';

    /** Numéro de compte : commence par la classe (1 à 7), 2 à 10 chiffres. */
    public const NUMERO_COMPTE = '/^[1-7]\d{1,9}$/';

    /** Code court (journal, famille) : majuscules et chiffres. */
    public const CODE_COURT = '/^[A-Z0-9_]{1,10}$/';
}
