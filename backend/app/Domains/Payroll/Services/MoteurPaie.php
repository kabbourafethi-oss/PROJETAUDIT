<?php

namespace App\Domains\Payroll\Services;

use App\Domains\Payroll\Enums\SensRubrique;
use App\Domains\Payroll\Enums\TypeOperande;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\OperandePaie;
use App\Domains\Payroll\Models\ParametresPaie;
use App\Domains\Payroll\Models\RubriquePaie;
use App\Domains\Payroll\Models\Salarie;
use App\Domains\Payroll\Models\TauxSocial;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Moteur de calcul du bulletin de paie (sans écriture en base).
 *
 * Les rubriques sont évaluées dans l'ordre : chacune calcule Nombre, Base et Taux à partir
 * d'opérandes, applique sa formule, arrondit au millime, puis ajoute (+1), retranche (−1) ou
 * ignore (0) son montant dans chacun des cinq cumuls. Un opérande « cumul courant » lit la
 * valeur des cumuls au moment où il est évalué : l'ordre des rubriques compte (l'IRPP vient
 * après les cotisations). Les cumuls « annuels » portent sur les bulletins VALIDÉS des mois
 * antérieurs de la même année.
 *
 * Calculs intermédiaires à 10 décimales (BCMath), arrondis au millime aux points prévus.
 */
final class MoteurPaie
{
    private const ECHELLE = 10;

    /** @var Collection<string, OperandePaie> */
    private Collection $operandes;

    /** @var Collection<string, TauxSocial> */
    private Collection $taux;

    private ParametresPaie $parametres;

    private Salarie $salarie;

    private int $mois;

    private Carbon $date;

    /** @var array<string, string> */
    private array $elements = [];

    /** @var array<string, BigDecimal> */
    private array $cumuls = [];

    /** @var array<string, BigDecimal> cumuls annuels antérieurs (brut…, et « R:<code> ») */
    private array $annuels = [];

    /** @var array<string, BigDecimal> valeurs des opérandes pour la rubrique en cours */
    private array $cache = [];

    /** @var array<string, string> dernière valeur de chaque opérande évalué (trace du bulletin) */
    private array $trace = [];

    /**
     * @param  array<string, string|int|float|null>  $elements  éléments variables saisis (code d'opérande → valeur)
     * @return array{lignes: list<array<string, mixed>>, cumuls: array<string, string>, montants: array<string, string>, trace: array<string, string>}
     */
    public function calculer(Salarie $salarie, int $annee, int $mois, array $elements = []): array
    {
        $this->salarie = $salarie;
        $this->mois = $mois;
        $this->date = Carbon::create($annee, $mois, 1)->endOfMonth()->startOfDay();
        $this->elements = array_map(fn ($v) => (string) ($v ?? '0'), array_change_key_case($elements, CASE_UPPER));
        $this->charger($salarie, $annee, $mois);

        $this->cumuls = array_fill_keys(RubriquePaie::CUMULS, BigDecimal::zero());
        $this->trace = [];
        $lignes = [];
        $montants = [];

        foreach ($this->rubriques($salarie) as $r) {
            $this->cache = []; // les cumuls ont pu évoluer depuis la rubrique précédente
            $termes = $r->formule->termes();
            $valeur = fn (string $terme) => in_array($terme, $termes, true) && $r->getAttribute($terme) !== null && $r->getAttribute($terme) !== ''
                ? $this->valeur((string) $r->getAttribute($terme), "rubrique {$r->code}")
                : null;

            $nombre = $valeur('nombre');
            $base = $valeur('base');
            $taux = $valeur('taux');
            $montant = $r->formule->calculer($nombre ?? BigDecimal::zero(), $base ?? BigDecimal::zero(), $taux ?? BigDecimal::zero())
                ->toScale(Montant::DECIMALES, RoundingMode::HalfUp);

            foreach (RubriquePaie::CUMULS as $c) {
                $contribution = $r->contribution($c);
                if ($contribution !== 0) {
                    $this->cumuls[$c] = $this->cumuls[$c]->plus($montant->multipliedBy($contribution));
                }
            }
            $montants[$r->code] = Montant::texte($montant);

            // Lignes nulles masquées, sauf l'impôt (IRPP, CSS) toujours affiché sur le bulletin
            if (! $montant->isZero() || $r->type === 'impot') {
                $lignes[] = [
                    'ordre' => $r->ordre,
                    'code' => $r->code,
                    'libelle' => $r->libelle,
                    'sens' => $r->sens->value,
                    'nombre' => $nombre !== null ? (string) $nombre->toScale(4, RoundingMode::HalfUp) : null,
                    'base' => $base !== null && $r->sens !== SensRubrique::Info ? Montant::texte($base->toScale(Montant::DECIMALES, RoundingMode::HalfUp)) : null,
                    'taux' => $taux !== null ? (string) $taux->toScale(4, RoundingMode::HalfUp) : null,
                    'montant' => Montant::texte($montant),
                    'imprimable' => $r->imprimable,
                ];
            }
        }

        return [
            'lignes' => $lignes,
            'cumuls' => array_map(fn (BigDecimal $v) => Montant::texte($v), $this->cumuls),
            'montants' => $montants,
            'trace' => $this->trace,
        ];
    }

    private function charger(Salarie $salarie, int $annee, int $mois): void
    {
        // Version de chaque opérande en vigueur à la fin du mois (la plus récente si plusieurs)
        $this->operandes = OperandePaie::withoutGlobalScopes()
            ->where('entreprise_id', $salarie->entreprise_id)
            ->enVigueurLe($this->date)
            ->orderByRaw('effet_debut IS NULL DESC')->orderBy('effet_debut')
            ->get()
            ->keyBy(fn (OperandePaie $o) => strtoupper($o->code));

        $this->taux = TauxSocial::withoutGlobalScopes()
            ->where('cabinet_id', $salarie->cabinet_id)
            ->enVigueurLe($this->date)
            ->orderBy('effet_debut')
            ->get()
            ->keyBy(fn (TauxSocial $t) => strtoupper($t->code));

        $this->parametres = ParametresPaie::withoutGlobalScopes()->firstOrNew(['entreprise_id' => $salarie->entreprise_id]);

        $this->annuels = [];
        $anterieurs = BulletinPaie::withoutGlobalScopes()
            ->where('salarie_id', $salarie->id)->where('annee', $annee)->where('mois', '<', $mois)->where('statut', 'valide')
            ->get();
        foreach ($anterieurs as $b) {
            foreach (RubriquePaie::CUMULS as $c) {
                $this->annuels[$c] = ($this->annuels[$c] ?? BigDecimal::zero())->plus(Montant::de((string) $b->getAttribute($c)));
            }
            foreach ($b->montants ?? [] as $code => $m) {
                $cle = 'R:'.strtoupper((string) $code);
                $this->annuels[$cle] = ($this->annuels[$cle] ?? BigDecimal::zero())->plus(Montant::de((string) $m));
            }
        }
    }

    /** @return Collection<int, RubriquePaie> */
    private function rubriques(Salarie $salarie): Collection
    {
        $requete = $salarie->modele_bulletin_id
            ? RubriquePaie::withoutGlobalScopes()->whereIn('id', fn ($q) => $q->select('rubrique_paie_id')->from('modele_bulletin_rubrique')->where('modele_bulletin_id', $salarie->modele_bulletin_id))
            : RubriquePaie::withoutGlobalScopes()->where('entreprise_id', $salarie->entreprise_id);

        return $requete->where('actif', true)->orderBy('ordre')->orderBy('code')->get();
    }

    /**
     * Valeur d'un terme : nombre littéral ou code d'opérande.
     *
     * @param  list<string>  $pile  opérandes en cours d'évaluation (détection des cycles)
     */
    private function valeur(string $terme, string $contexte, array $pile = []): BigDecimal
    {
        $terme = trim($terme);
        if (preg_match('/^-?\d+(\.\d+)?$/', str_replace(',', '.', $terme))) {
            return BigDecimal::of(str_replace(',', '.', $terme));
        }

        $code = strtoupper($terme);
        if (isset($this->cache[$code])) {
            return $this->cache[$code];
        }
        if (in_array($code, $pile, true)) {
            throw new ErreurPaie('Formule circulaire : '.implode(' → ', [...$pile, $code]).'.');
        }
        $operande = $this->operandes->get($code)
            ?? throw new ErreurPaie("Opérande « {$terme} » inconnu ou hors période de validité ({$contexte}).");

        $v = $this->evaluer($operande, [...$pile, $code]);
        $this->trace[$code] = (string) $v->toScale(Montant::DECIMALES, RoundingMode::HalfUp);

        return $this->cache[$code] = $v;
    }

    /** @param list<string> $pile */
    private function evaluer(OperandePaie $o, array $pile): BigDecimal
    {
        $d = $o->definition;
        $contexte = "opérande {$o->code}";
        $sous = fn (mixed $t) => $this->valeur((string) $t, $contexte, $pile);

        return match ($o->type) {
            TypeOperande::Constante => BigDecimal::of((string) ($d['valeur'] ?? '0')),
            TypeOperande::Salarie => $this->champSalarie((string) ($d['champ'] ?? ''), $contexte),
            TypeOperande::Saisie => BigDecimal::of(str_replace(',', '.', $this->elements[strtoupper($o->code)] ?? (string) ($d['defaut'] ?? '0'))),
            TypeOperande::Parametre => $this->parametre((string) ($d['cle'] ?? ''), $contexte),
            TypeOperande::TauxSocial => $this->tauxSocial((string) ($d['code'] ?? ''), (string) ($d['part'] ?? 'salarial'), $contexte),
            TypeOperande::Cumul => $this->cumul((string) ($d['portee'] ?? 'courant'), (string) ($d['source'] ?? ''), $contexte),
            TypeOperande::Calcul => $this->calcul($d, $sous),
            TypeOperande::Test => $this->test($d, $sous) ? $sous($d['alors'] ?? '0') : $sous($d['sinon'] ?? '0'),
            TypeOperande::Tranche => $this->tranche($d, $sous),
        };
    }

    private function champSalarie(string $champ, string $contexte): BigDecimal
    {
        $s = $this->salarie;

        return match ($champ) {
            'salaire_base' => Montant::de($s->salaire_base),
            'taux_horaire' => Montant::de($s->taux_horaire),
            'heures_mensuelles' => BigDecimal::of((string) ($s->heures_mensuelles ?? $this->parametres->heures_mensuelles)),
            'chef_famille' => BigDecimal::of($s->chef_famille ? 1 : 0),
            'enfants_charge' => BigDecimal::of($s->enfants_charge),
            'enfants_etudiants' => BigDecimal::of($s->enfants_etudiants),
            'enfants_handicapes' => BigDecimal::of($s->enfants_handicapes),
            'anciennete_mois' => BigDecimal::of(max(0, (int) $s->date_embauche->diffInMonths($this->date))),
            default => throw new ErreurPaie("Champ salarié « {$champ} » inconnu ({$contexte})."),
        };
    }

    private function parametre(string $cle, string $contexte): BigDecimal
    {
        $p = $this->parametres;

        return match ($cle) {
            'mode_irpp_ajuste' => BigDecimal::of($p->mode_irpp === 'ajuste' ? 1 : 0),
            'mois_reference' => BigDecimal::of($p->mois_reference),
            'mois' => BigDecimal::of($this->mois),
            'mois_restants' => BigDecimal::of(max(1, $p->mois_reference - $this->mois + 1)),
            'taux_accident_travail' => BigDecimal::of((string) $p->taux_accident_travail),
            'taux_tfp' => BigDecimal::of((string) $p->taux_tfp),
            default => throw new ErreurPaie("Paramètre « {$cle} » inconnu ({$contexte})."),
        };
    }

    private function tauxSocial(string $code, string $part, string $contexte): BigDecimal
    {
        $code = strtoupper($code === 'REGIME' ? $this->salarie->regime : $code);
        $t = $this->taux->get($code)
            ?? throw new ErreurPaie("Aucun taux social « {$code} » en vigueur au {$this->date->format('d/m/Y')} ({$contexte}).");

        return BigDecimal::of((string) ($part === 'patronal' ? $t->taux_patronal : $t->taux_salarial));
    }

    private function cumul(string $portee, string $source, string $contexte): BigDecimal
    {
        $source = str_starts_with(strtoupper($source), 'R:') ? 'R:'.strtoupper(substr($source, 2)) : strtolower($source);

        if ($portee === 'annuel') {
            return $this->annuels[$source] ?? BigDecimal::zero();
        }
        if (str_starts_with($source, 'R:')) {
            throw new ErreurPaie("Un cumul courant porte sur un cumul du bulletin, pas sur une rubrique ({$contexte}).");
        }

        return $this->cumuls[$source] ?? throw new ErreurPaie("Cumul « {$source} » inconnu ({$contexte}).");
    }

    /**
     * Calcul de gauche à droite : ((0 op1 v1) op2 v2)…, arrondi final facultatif.
     *
     * @param  array<string, mixed>  $d
     * @param  callable(mixed): BigDecimal  $sous
     */
    private function calcul(array $d, callable $sous): BigDecimal
    {
        $acc = BigDecimal::zero();
        foreach ((array) ($d['lignes'] ?? []) as $l) {
            $v = $sous($l['valeur'] ?? '0');
            $acc = match ($l['op'] ?? '+') {
                '-' => $acc->minus($v),
                '*' => $acc->multipliedBy($v)->toScale(self::ECHELLE, RoundingMode::HalfUp),
                '/' => $v->isZero() ? BigDecimal::zero() : $acc->dividedBy($v, self::ECHELLE, RoundingMode::HalfUp),
                default => $acc->plus($v),
            };
        }

        if (! isset($d['arrondi']) || $d['arrondi'] === '') {
            return $acc;
        }

        // « sup » : fraction de dinar comptée pour un dinar entier (art. 44-I du code de l'IRPP)
        return $d['arrondi'] === 'sup'
            ? $acc->toScale(0, RoundingMode::Ceiling)
            : $acc->toScale((int) $d['arrondi'], RoundingMode::HalfUp);
    }

    /**
     * Conditions combinées de gauche à droite (le lien d'une condition la relie à la précédente).
     *
     * @param  array<string, mixed>  $d
     * @param  callable(mixed): BigDecimal  $sous
     */
    private function test(array $d, callable $sous): bool
    {
        $resultat = null;
        foreach ((array) ($d['conditions'] ?? []) as $c) {
            $g = $sous($c['gauche'] ?? '0');
            $dr = $sous($c['droite'] ?? '0');
            $cmp = $g->compareTo($dr);
            $vrai = match ($c['comparateur'] ?? '=') {
                '<' => $cmp < 0,
                '<=' => $cmp <= 0,
                '>' => $cmp > 0,
                '>=' => $cmp >= 0,
                '<>' => $cmp !== 0,
                default => $cmp === 0,
            };
            $resultat = $resultat === null ? $vrai : (($c['lien'] ?? 'ET') === 'OU' ? ($resultat || $vrai) : ($resultat && $vrai));
        }

        return (bool) $resultat;
    }

    /**
     * Barème : progressif (somme des parts de base × taux % par tranche) ou valeur de la tranche atteinte.
     *
     * @param  array<string, mixed>  $d
     * @param  callable(mixed): BigDecimal  $sous
     */
    private function tranche(array $d, callable $sous): BigDecimal
    {
        $base = $sous($d['base'] ?? '0');
        $progressif = ($d['mode'] ?? 'progressif') === 'progressif';
        $total = BigDecimal::zero();

        foreach ((array) ($d['lignes'] ?? []) as $l) {
            $de = BigDecimal::of((string) ($l['de'] ?? '0'));
            $a = isset($l['a']) && $l['a'] !== '' ? BigDecimal::of((string) $l['a']) : null;
            $taux = BigDecimal::of((string) ($l['taux'] ?? '0'));

            if (! $progressif) {
                if ($base->isGreaterThanOrEqualTo($de) && ($a === null || $base->isLessThan($a))) {
                    return $taux;
                }

                continue;
            }

            $haut = $a === null || $base->isLessThan($a) ? $base : $a;
            if ($haut->isGreaterThan($de)) {
                $total = $total->plus($haut->minus($de)->multipliedBy($taux)->dividedBy(100, self::ECHELLE, RoundingMode::HalfUp));
            }
        }

        return $progressif ? $total : BigDecimal::zero();
    }
}
