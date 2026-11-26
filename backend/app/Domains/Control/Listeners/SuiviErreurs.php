<?php

namespace App\Domains\Control\Listeners;

use App\Domains\Accounting\Models\Import;
use App\Domains\Control\Models\JournalErreur;

/**
 * Alimente le suivi des erreurs à partir des traitements qui échouent :
 * import d'écritures en erreur (contrôle ou intégration), en échec technique.
 * (La lecture OCR signale ses échecs directement, voir AnalyserDocument.)
 */
final class SuiviErreurs
{
    private const STATUTS_IMPORT = [
        'erreurs' => ['erreur', 'contient des lignes en erreur : rien n’a été importé'],
        'termine_avec_erreurs' => ['alerte', 'terminé avec des pièces non importées'],
        'echec' => ['erreur', 'a échoué'],
    ];

    public static function enregistrer(): void
    {
        Import::updated(function (Import $import) {
            if (! $import->wasChanged('statut') || ! isset(self::STATUTS_IMPORT[$import->statut])) {
                return;
            }
            [$type, $texte] = self::STATUTS_IMPORT[$import->statut];
            JournalErreur::signaler(
                $import->cabinet_id,
                $import->entreprise_id,
                'import_ecritures',
                "Import « {$import->fichier_nom} » {$texte}".($import->nb_erreurs ? " ({$import->nb_erreurs} erreur(s))." : '.'),
                $type,
                ['import_id' => $import->id, 'lien' => '/comptabilite/import'],
            );
        });
    }
}
