<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Models\Salarie;
use App\Domains\Payroll\Services\EtatsPaie;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * États de paie : journal, récapitulatif par rubrique, déclaration CNSS, ordre de virement
 * (JSON pour l'écran, ?format=xlsx|pdf pour l'export), certificat de retenue IRPP et
 * attestation de salaire (PDF par salarié).
 */
class EtatsPaieController
{
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly EtatsPaie $etats,
        private readonly Exporteur $exporteur,
    ) {}

    public function journal(Request $request): Response
    {
        ['annee' => $a, 'mois' => $m] = $this->periode($request);
        $r = $this->etats->journal($this->entreprise(), $a, $m);
        if ($this->format($request) === 'json') {
            return response()->json(['data' => $r]);
        }

        $mt = fn (string $c, string $l) => ['cle' => $c, 'libelle' => $l, 'type' => 'montant'];

        return $this->exporteur->telecharger(new Tableau(
            'Journal de paie', $this->sousTitre($a, $m),
            [['cle' => 'matricule', 'libelle' => 'Matricule'], ['cle' => 'nom', 'libelle' => 'Salarié'], $mt('brut', 'Brut'), $mt('cot_sal', 'CNSS'), $mt('imposable', 'Imposable'),
                $mt('irpp', 'IRPP'), $mt('css', 'CSS'), $mt('net', 'Net à payer'), $mt('cot_pat', 'Charges patronales')],
            $r['lignes'], ['matricule' => 'TOTAL', 'nom' => ''] + $r['totaux'], true,
        ), $this->format($request));
    }

    public function recapitulatif(Request $request): Response
    {
        ['annee' => $a, 'mois' => $m] = $this->periode($request);
        $r = $this->etats->recapitulatif($this->entreprise(), $a, $m);
        if ($this->format($request) === 'json') {
            return response()->json(['data' => $r]);
        }

        return $this->exporteur->telecharger(new Tableau(
            'Récapitulatif de paie par rubrique', $this->sousTitre($a, $m),
            [['cle' => 'code', 'libelle' => 'Code'], ['cle' => 'libelle', 'libelle' => 'Rubrique'], ['cle' => 'sens', 'libelle' => 'Sens'], ['cle' => 'salaries', 'libelle' => 'Salariés'], ['cle' => 'montant', 'libelle' => 'Montant', 'type' => 'montant']],
            $r,
        ), $this->format($request));
    }

    public function cnss(Request $request): Response
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'trimestre' => ['required', 'integer', 'min:1', 'max:4']]);
        $r = $this->etats->cnss($this->entreprise(), (int) $p['annee'], (int) $p['trimestre']);
        if ($this->format($request) === 'json') {
            return response()->json(['data' => $r]);
        }

        $noms = array_map(fn (int $m) => ucfirst(self::MOIS[$m - 1]), $r['mois']);
        $mt = fn (string $c, string $l) => ['cle' => $c, 'libelle' => $l, 'type' => 'montant'];
        $c = $r['cotisations'];

        return $this->exporteur->telecharger(new Tableau(
            "Déclaration des salaires CNSS — {$p['trimestre']}e trimestre {$p['annee']}",
            $this->contexte->entreprise()->raison_sociale." — cotisations : salariale {$c['salariale']}, patronale {$c['patronale']}, accident de travail {$c['accident_travail']}, total {$c['total']} TND",
            [['cle' => 'matricule_cnss', 'libelle' => 'Matricule CNSS'], ['cle' => 'cin', 'libelle' => 'CIN'], ['cle' => 'nom', 'libelle' => 'Nom et prénom'],
                $mt('m1', $noms[0]), $mt('m2', $noms[1]), $mt('m3', $noms[2]), $mt('total', 'Total trimestre')],
            $r['lignes'], ['matricule_cnss' => 'TOTAL', 'cin' => '', 'nom' => ''] + $r['totaux'], true,
        ), $this->format($request));
    }

    public function virement(Request $request): Response
    {
        ['annee' => $a, 'mois' => $m] = $this->periode($request);
        $r = $this->etats->virement($this->entreprise(), $a, $m);
        if ($this->format($request) === 'json') {
            return response()->json(['data' => $r]);
        }

        return $this->exporteur->telecharger(new Tableau(
            'Ordre de virement des salaires', $this->sousTitre($a, $m).' — à débiter du compte de l’entreprise',
            [['cle' => 'matricule', 'libelle' => 'Matricule'], ['cle' => 'nom', 'libelle' => 'Bénéficiaire'], ['cle' => 'banque', 'libelle' => 'Banque'], ['cle' => 'rib', 'libelle' => 'RIB'], ['cle' => 'net', 'libelle' => 'Montant', 'type' => 'montant']],
            $r['virements'], ['matricule' => 'TOTAL', 'nom' => '', 'banque' => '', 'rib' => '', 'net' => $r['total_virements']],
        ), $this->format($request));
    }

    /** Certificat de retenue d'impôt (IRPP) ou attestation de salaire, PDF annuel par salarié. */
    public function document(Request $request, int $salarieId, string $type): Response
    {
        $annee = (int) $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100']])['annee'];
        $salarie = Salarie::duDossier($this->entreprise())->withTrashed()->findOrFail($salarieId);
        $cumuls = $this->etats->annuel($salarie, $annee);
        if ($request->input('format') === 'json') {
            return response()->json(['data' => $cumuls]);
        }

        $vue = $type === 'certificat' ? 'exports.certificat-irpp' : 'exports.attestation-salaire';
        $nom = sprintf('%s-%s-%d.pdf', $type === 'certificat' ? 'certificat-irpp' : 'attestation-salaire', $salarie->matricule, $annee);

        return Pdf::loadView($vue, ['s' => $salarie, 'c' => $cumuls, 'annee' => $annee, 'entreprise' => $this->contexte->entreprise(), 'mois' => self::MOIS])
            ->setPaper('a4')->download($nom);
    }

    /** @return array{annee: int, mois: int} */
    private function periode(Request $request): array
    {
        $p = $request->validate(['annee' => ['required', 'integer', 'min:2000', 'max:2100'], 'mois' => ['required', 'integer', 'min:1', 'max:12']]);

        return ['annee' => (int) $p['annee'], 'mois' => (int) $p['mois']];
    }

    private function format(Request $request): string
    {
        $f = (string) $request->input('format', 'json');

        return in_array($f, ['xlsx', 'pdf'], true) ? $f : 'json';
    }

    private function sousTitre(int $annee, int $mois): string
    {
        return $this->contexte->entreprise()->raison_sociale.' — '.self::MOIS[$mois - 1].' '.$annee;
    }

    private function entreprise(): int
    {
        return $this->contexte->entreprise()->id;
    }
}
