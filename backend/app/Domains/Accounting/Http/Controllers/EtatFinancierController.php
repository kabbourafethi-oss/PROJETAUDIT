<?php

namespace App\Domains\Accounting\Http\Controllers;

use App\Domains\Accounting\Models\ModeleEtat;
use App\Domains\Accounting\Services\EtatsFinanciers\GenerateurEtat;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use App\Support\Montant;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * États financiers SCE du dossier et de l'exercice en cours : bilan, état de résultat,
 * flux de trésorerie (modèles autorisé et de référence), liasse PDF et classeur RNE.
 */
class EtatFinancierController
{
    /** type demandé → codes des modèles utilisés et titre officiel */
    private const ETATS = [
        'bilan_actif' => ['BILAN_ACTIF', 'Bilan — actifs'],
        'bilan_passif' => ['BILAN_PASSIF', 'Bilan — capitaux propres et passifs'],
        'resultat' => ['RESULTAT', 'État de résultat'],
        'flux_autorise' => ['FLUX_AUTORISE', 'État des flux de trésorerie (modèle autorisé)'],
        'flux_reference' => ['FLUX_REFERENCE', 'État des flux de trésorerie (modèle de référence)'],
    ];

    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly GenerateurEtat $generateur,
        private readonly Exporteur $exporteur,
    ) {}

    /** Bilan (actif + passif) avec contrôle d'équilibre. */
    public function bilan(Request $request): Response
    {
        $actif = $this->etat('bilan_actif');
        $passif = $this->etat('bilan_passif');
        $controle = [
            'total_actif' => collect($actif['lignes'])->firstWhere('code', 'ACT')['n'] ?? null,
            'total_passif' => collect($passif['lignes'])->firstWhere('code', 'CPP')['n'] ?? null,
        ];
        $controle['equilibre'] = $controle['total_actif'] !== null && $controle['total_actif'] === $controle['total_passif'];

        return $this->repondre($request, [['bilan_actif', $actif], ['bilan_passif', $passif]], ['actif' => $actif, 'passif' => $passif, 'controle' => $controle], 'Bilan');
    }

    public function resultat(Request $request): Response
    {
        $etat = $this->etat('resultat');

        return $this->repondre($request, [['resultat', $etat]], $etat, 'État de résultat');
    }

    public function flux(Request $request): Response
    {
        $request->validate(['modele' => ['nullable', 'in:autorise,reference']]);
        $type = 'flux_'.$request->input('modele', 'autorise');
        $etat = $this->etat($type);

        // Contrôle : trésorerie début + variation = trésorerie fin
        // (la variation est le dernier total du modèle, avant les lignes de trésorerie début / fin)
        $lignes = collect($etat['lignes']);
        $v = $lignes->last(fn ($l) => $l['type'] === 'total')['n'] ?? '0';
        $debut = $lignes->firstWhere('type', 'tresorerie_debut')['n'] ?? '0';
        $fin = $lignes->firstWhere('type', 'tresorerie_fin')['n'] ?? '0';
        $etat['controle'] = [
            'variation' => $v,
            'ecart' => Montant::texte(Montant::de($debut)->plus(Montant::de($v))->minus(Montant::de($fin))),
        ];

        return $this->repondre($request, [[$type, $etat]], $etat, self::ETATS[$type][1]);
    }

    /** Liasse : couverture + bilan + état de résultat + flux (PDF). */
    public function liasse(Request $request): Response
    {
        $request->validate(['flux' => ['nullable', 'in:autorise,reference']]);
        $types = ['bilan_actif', 'bilan_passif', 'resultat', 'flux_'.$request->input('flux', 'autorise')];
        $etats = array_map(fn ($t) => ['titre' => self::ETATS[$t][1], 'donnees' => $this->etat($t)], $types);

        $e = $this->contexte->entreprise();
        $x = $this->contexte->exercice();

        return $this->exporteur->etatsFinanciers($etats, $e, $x, true, "etats-financiers-{$e->code}-{$x->code}");
    }

    /**
     * Classeur des états financiers pour le dépôt au RNE (une feuille par état, N et N−1).
     * ⚠ Le format officiel de dépôt (gabarit RNE) reste à confirmer.
     */
    public function rne(Request $request): Response
    {
        $tableaux = [];
        foreach (['bilan_actif', 'bilan_passif', 'resultat', 'flux_autorise'] as $t) {
            $tableaux[] = $this->tableau($t, $this->etat($t));
        }
        $e = $this->contexte->entreprise();

        return $this->exporteur->classeur($tableaux, "rne-etats-financiers-{$e->code}-{$this->contexte->exercice()->code}");
    }

    /** @return array{modele: array<string, mixed>, exercice: string, exercice_precedent: ?string, lignes: list<array<string, mixed>>} */
    private function etat(string $type): array
    {
        $modele = ModeleEtat::where('code', self::ETATS[$type][0])->first()
            ?? throw ValidationException::withMessages(['modele' => 'Modèle « '.self::ETATS[$type][0].' » introuvable : réinitialisez les modèles d’états du cabinet.']);

        try {
            return $this->generateur->generer($modele, $this->contexte->exercice());
        } catch (\InvalidArgumentException $ex) {
            throw ValidationException::withMessages(['modele' => $ex->getMessage()]);
        }
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $etats
     * @param  array<string, mixed>  $json
     */
    private function repondre(Request $request, array $etats, array $json, string $nom): Response
    {
        $request->validate(['format' => ['nullable', 'in:json,xlsx,pdf']]);
        $format = $request->input('format', 'json');
        $e = $this->contexte->entreprise();
        $x = $this->contexte->exercice();

        return match ($format) {
            'pdf' => $this->exporteur->etatsFinanciers(
                array_map(fn ($p) => ['titre' => self::ETATS[$p[0]][1], 'donnees' => $p[1]], $etats), $e, $x, false, "{$nom}-{$e->code}-{$x->code}",
            ),
            'xlsx' => $this->exporteur->classeur(array_map(fn ($p) => $this->tableau($p[0], $p[1]), $etats), "{$nom}-{$e->code}-{$x->code}"),
            default => response()->json(['data' => $json]),
        };
    }

    /** @param array<string, mixed> $etat */
    private function tableau(string $type, array $etat): Tableau
    {
        $e = $this->contexte->entreprise();

        return new Tableau(
            self::ETATS[$type][1],
            "{$e->raison_sociale} — exercice clos le ".$this->contexte->exercice()->date_fin->format('d/m/Y').' — en dinars tunisiens',
            [
                ['cle' => 'libelle', 'libelle' => 'Rubriques'],
                ['cle' => 'note', 'libelle' => 'Notes'],
                ['cle' => 'n', 'libelle' => (string) $etat['exercice'], 'type' => 'montant'],
                ['cle' => 'n1', 'libelle' => (string) ($etat['exercice_precedent'] ?? '—'), 'type' => 'montant'],
            ],
            array_map(fn ($l) => $l + ['_style' => $l['type'] === 'titre' ? 'titre' : ($l['gras'] ? 'total' : null)], $etat['lignes']),
        );
    }
}
