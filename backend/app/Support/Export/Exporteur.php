<?php

namespace App\Support\Export;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exporte un Tableau en Excel (.xlsx) ou en PDF.
 *
 * Note : dans le fichier Excel, les montants sont écrits comme nombres (la cellule Excel
 * est un flottant par nature) avec un format à 3 décimales ; les calculs restent en décimal exact.
 */
final class Exporteur
{
    public function telecharger(Tableau $t, string $format): Response
    {
        return match ($format) {
            'xlsx' => $this->xlsx($t),
            'pdf' => $this->pdf($t),
            default => abort(422, 'Format inconnu.'),
        };
    }

    private function nomFichier(Tableau $t, string $extension): string
    {
        return Str::slug($t->titre.' '.$t->sousTitre).'.'.$extension;
    }

    private function xlsx(Tableau $t): BinaryFileResponse
    {
        $chemin = tempnam(sys_get_temp_dir(), 'etat').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($chemin);

        $gras = (new Style)->withFontBold(true);
        $montant = (new Style)->withFormat('#,##0.000');
        $montantGras = $montant->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle([$t->titre], $gras->withFontSize(14)));
        $writer->addRow(Row::fromValues([$t->sousTitre]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(array_column($t->colonnes, 'libelle'), $gras->withBackgroundColor('E8EFFF')));

        $ecrire = function (array $ligne, bool $total) use ($writer, $t, $montant, $montantGras, $gras) {
            $cellules = [];
            foreach ($t->colonnes as $c) {
                $v = $ligne[$c['cle']] ?? null;
                if (($c['type'] ?? 'texte') === 'montant' && $v !== null && $v !== '') {
                    $cellules[] = Cell::fromValue((float) $v, $total ? $montantGras : $montant);
                } else {
                    $cellules[] = Cell::fromValue($v === null ? '' : (string) $v, $total ? $gras : null);
                }
            }
            $writer->addRow(new Row($cellules));
        };

        foreach ($t->lignes as $ligne) {
            $ecrire($ligne, in_array($ligne['_style'] ?? null, ['titre', 'total'], true));
        }
        if ($t->totaux) {
            $ecrire($t->totaux, true);
        }

        $writer->close();

        return response()->download($chemin, $this->nomFichier($t, 'xlsx'))->deleteFileAfterSend();
    }

    private function pdf(Tableau $t): Response
    {
        return Pdf::loadView('exports.tableau', ['t' => $t])
            ->setPaper('a4', $t->paysage ? 'landscape' : 'portrait')
            ->download($this->nomFichier($t, 'pdf'));
    }

    /**
     * Classeur Excel à plusieurs feuilles (une par tableau).
     *
     * @param  list<Tableau>  $tableaux
     */
    public function classeur(array $tableaux, string $nomFichier): BinaryFileResponse
    {
        $chemin = tempnam(sys_get_temp_dir(), 'classeur').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($chemin);
        $gras = (new Style)->withFontBold(true);
        $montant = (new Style)->withFormat('#,##0.000');

        foreach ($tableaux as $i => $t) {
            $feuille = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $feuille->setName(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $t->titre) ?? 'Feuille', 0, 31));
            $writer->addRow(Row::fromValuesWithStyle([$t->titre], $gras->withFontSize(13)));
            $writer->addRow(Row::fromValues([$t->sousTitre]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle(array_column($t->colonnes, 'libelle'), $gras->withBackgroundColor('E8EFFF')));
            foreach ($t->lignes as $ligne) {
                $fort = in_array($ligne['_style'] ?? null, ['titre', 'total'], true);
                $writer->addRow(new Row(array_map(function ($c) use ($ligne, $fort, $montant, $gras) {
                    $v = $ligne[$c['cle']] ?? null;

                    return ($c['type'] ?? 'texte') === 'montant' && $v !== null && $v !== ''
                        ? Cell::fromValue((float) $v, $fort ? $montant->withFontBold(true) : $montant)
                        : Cell::fromValue($v === null ? '' : (string) $v, $fort ? $gras : null);
                }, $t->colonnes)));
            }
        }
        $writer->close();

        return response()->download($chemin, Str::slug($nomFichier).'.xlsx')->deleteFileAfterSend();
    }

    /**
     * PDF d'états financiers au format SCE (en-tête société, colonnes Notes / N / N−1).
     *
     * @param  list<array{titre: string, donnees: array<string, mixed>}>  $etats
     */
    public function etatsFinanciers(array $etats, Entreprise $entreprise, Exercice $exercice, bool $couverture, string $nomFichier): Response
    {
        return Pdf::loadView('exports.etats-financiers', compact('etats', 'entreprise', 'exercice', 'couverture'))
            ->setPaper('a4', 'portrait')
            ->download(Str::slug($nomFichier).'.pdf');
    }

    /** Montant au format d'affichage tunisien : 1 234,500. */
    public static function montant(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        [$entier, $dec] = array_pad(explode('.', (string) $v), 2, '000');
        $signe = str_starts_with($entier, '-') ? '-' : '';
        $entier = ltrim($entier, '-');

        return $signe.strrev(implode("\u{00A0}", str_split(strrev($entier), 3))).','.str_pad(substr($dec, 0, 3), 3, '0');
    }
}
