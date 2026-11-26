<?php

namespace App\Support\Fichiers;

use DateTimeInterface;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Lecture d'un fichier tabulaire (XLSX ou CSV) : première feuille, valeurs en texte,
 * dates Excel converties en AAAA-MM-JJ, lignes vides ignorées.
 */
final class LecteurTableur
{
    /**
     * @param  string|null  $separateur  CSV : null = détection automatique (« ; » ou « , »)
     * @param  int  $ligneEntete  numéro (1-based) de la ligne d'en-têtes
     * @return array{entetes: list<string>, lignes: list<list<string>>}
     */
    public static function lire(string $cheminAbsolu, string $extension, ?string $separateur = null, int $ligneEntete = 1): array
    {
        if (strtolower($extension) === 'xlsx') {
            $reader = new XlsxReader;
        } else {
            $handle = fopen($cheminAbsolu, 'r') ?: throw new RuntimeException('Fichier illisible.');
            $premiere = (string) fgets($handle);
            fclose($handle);
            $separateur ??= substr_count($premiere, ';') >= substr_count($premiere, ',') ? ';' : ',';
            $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $separateur));
        }

        $reader->open($cheminAbsolu);
        $lignes = [];
        foreach ($reader->getSheetIterator() as $feuille) {
            foreach ($feuille->getRowIterator() as $row) {
                $lignes[] = array_map(function ($c) {
                    $v = $c->getValue();

                    return $v instanceof DateTimeInterface ? $v->format('Y-m-d') : trim((string) $v);
                }, $row->cells);
            }
            break;
        }
        $reader->close();

        $lignes = array_slice($lignes, max(0, $ligneEntete - 1));
        $entetes = array_map('strval', array_shift($lignes) ?? []);

        return ['entetes' => $entetes, 'lignes' => array_values(array_filter($lignes, fn ($l) => implode('', $l) !== ''))];
    }
}
