<?php

namespace App\Domains\Accounting\Enums;

enum SourceEcriture: string
{
    case Manuelle = 'manuelle';
    case Import = 'import';
    case Modele = 'modele';
    case Ocr = 'ocr';
    case Releve = 'releve';
    case Paie = 'paie';
    case Immobilisation = 'immobilisation';
    case Integration = 'integration';
    case Contrepassation = 'contrepassation';
    case ANouveaux = 'a_nouveaux';
}
