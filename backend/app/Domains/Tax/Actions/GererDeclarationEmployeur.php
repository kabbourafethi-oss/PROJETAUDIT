<?php

namespace App\Domains\Tax\Actions;

use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Payroll\Models\BulletinPaie;
use App\Domains\Payroll\Models\Salarie;
use App\Domains\Tax\Data\CodesDeclarationEmployeur;
use App\Domains\Tax\Models\DeclarationEmployeur;
use App\Domains\Tax\Models\DeclarationMensuelle;
use App\Domains\Tax\Models\LigneDeclarationEmployeur;
use App\Domains\Tax\Models\RubriqueDm;
use App\Domains\Tax\Services\LignesDm;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Déclaration employeur annuelle.
 *
 *  - Annexe I : un bénéficiaire par salarié, à partir des bulletins VALIDÉS de l'année
 *    (revenu imposable, IRPP retenu, CSS, net servi) ;
 *  - autres annexes : retenues à la source des écritures validées (mêmes lignes et mêmes règles
 *    de rattachement que la DM), regroupées par code de nature (code DE de la rubrique DM :
 *    A213-0, A214-1, A513…) et par bénéficiaire (tiers de la ligne,
 *    sinon premier tiers de l'écriture) ; assiette = retenue × 100 ÷ taux ;
 *  - les lignes manuelles sont conservées d'une génération à l'autre ;
 *  - lignes numérotées (ordre) par annexe, code et bénéficiaire, lignes manuelles à la suite ;
 *  - contrôle : total retenu par code = total des rubriques DM correspondantes des DM clôturées.
 */
final class GererDeclarationEmployeur
{
    public function __construct(private readonly LignesDm $lignesDm) {}

    public function generer(Entreprise $entreprise, int $annee): DeclarationEmployeur
    {
        $declaration = DeclarationEmployeur::withoutGlobalScopes()->firstOrCreate(
            ['entreprise_id' => $entreprise->id, 'annee' => $annee],
            ['cabinet_id' => $entreprise->cabinet_id],
        );
        if ($declaration->statut === 'cloturee') {
            throw new LogicException('La déclaration employeur est clôturée : rouvrez-la pour la régénérer.');
        }

        DB::transaction(function () use ($declaration, $entreprise, $annee) {
            $declaration->lignes()->where('manuelle', false)->delete();
            $lignes = [...$this->annexeSalaries($entreprise, $annee), ...$this->annexesRetenues($entreprise, $annee)];
            foreach ($lignes as $l) {
                $declaration->lignes()->create($l);
            }
            $this->numeroter($declaration);
            $declaration->touch();
        });

        return $declaration->refresh();
    }

    /** Numérote les lignes : annexe, lignes calculées (code, bénéficiaire), puis lignes manuelles. */
    public function numeroter(DeclarationEmployeur $d): void
    {
        $lignes = LigneDeclarationEmployeur::where('declaration_id', $d->id)->get()
            ->sortBy(fn (LigneDeclarationEmployeur $l) => sprintf('%d|%d|%s|%s|%010d', $l->annexe, (int) $l->manuelle, $l->code, mb_strtolower($l->beneficiaire), $l->id))->values();
        foreach ($lignes as $i => $l) {
            if ($l->ordre !== $i + 1) {
                $l->update(['ordre' => $i + 1]);
            }
        }
    }

    public function cloturer(DeclarationEmployeur $d): DeclarationEmployeur
    {
        $d->update(['statut' => 'cloturee', 'cloturee_le' => now()]);

        return $d;
    }

    public function rouvrir(DeclarationEmployeur $d): DeclarationEmployeur
    {
        $d->update(['statut' => 'brouillon', 'cloturee_le' => null]);

        return $d;
    }

    /**
     * Récapitulatif par code de nature (libellé de la nomenclature, taux s'il est unique).
     *
     * @return list<array{annexe: int, code: string, libelle: string, taux: ?string, beneficiaires: int, assiette: string, retenue: string, css: string, net_servi: string}>
     */
    public function recapitulatif(DeclarationEmployeur $d): array
    {
        return $d->lignes()->get()->groupBy(fn (LigneDeclarationEmployeur $l) => $l->code)->map(function ($groupe) {
            /** @var LigneDeclarationEmployeur $premier */
            $premier = $groupe->first();
            $somme = fn (string $champ) => Montant::texte($groupe->reduce(fn (BigDecimal $a, LigneDeclarationEmployeur $l) => $a->plus(Montant::de((string) $l->{$champ})), BigDecimal::zero()));
            $taux = $groupe->pluck('taux')->filter(fn ($t) => $t !== null)->unique()->values();

            return [
                'annexe' => $premier->annexe, 'code' => $premier->code,
                'libelle' => CodesDeclarationEmployeur::CODES[$premier->code][0] ?? $premier->code,
                'taux' => $taux->count() === 1 ? (string) $taux->first() : null,
                'beneficiaires' => $groupe->pluck('beneficiaire')->unique()->count(),
                'assiette' => $somme('assiette'), 'retenue' => $somme('retenue'), 'css' => $somme('css'), 'net_servi' => $somme('net_servi'),
            ];
        })->sortBy(fn ($r) => sprintf('%d|%s', $r['annexe'], $r['code']))->values()->all();
    }

    /**
     * Contrôle avec les DM clôturées (dernière version de chaque mois) : par code de nature, total retenu
     * de la déclaration (CSS de l'annexe I comprise, sous A123) = total des rubriques DM rattachées à ce code.
     *
     * @return list<array{code: string, libelle: string, declaration: string, dm: string, ecart: string, ok: bool}>
     */
    public function controles(DeclarationEmployeur $d): array
    {
        $dms = DeclarationMensuelle::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->where('annee', $d->annee)
            ->where('statut', 'cloturee')->with('lignes')->orderBy('version')->get()->groupBy('mois')->map->last();

        $codesDe = RubriqueDm::withoutGlobalScopes()->where('entreprise_id', $d->entreprise_id)->whereNotNull('code_de')->pluck('code_de', 'code');
        $totalDm = [];
        foreach ($dms as $dm) {
            foreach ($dm->lignes as $l) {
                if ($code = $codesDe[$l->code] ?? null) {
                    $totalDm[$code] = ($totalDm[$code] ?? BigDecimal::zero())->plus(Montant::de((string) $l->montant));
                }
            }
        }

        $parCode = [];
        foreach ($d->lignes()->get() as $l) {
            $parCode[$l->code] = ($parCode[$l->code] ?? BigDecimal::zero())->plus(Montant::de((string) $l->retenue));
            if (! Montant::de((string) $l->css)->isZero()) {
                $parCode['A123'] = ($parCode['A123'] ?? BigDecimal::zero())->plus(Montant::de((string) $l->css));
            }
        }

        $codes = array_unique([...array_keys($parCode), ...array_keys($totalDm)]);
        sort($codes);

        return array_values(array_filter(array_map(function (string $code) use ($parCode, $totalDm) {
            $de = $parCode[$code] ?? BigDecimal::zero();
            $dm = $totalDm[$code] ?? BigDecimal::zero();

            return [
                'code' => $code, 'libelle' => CodesDeclarationEmployeur::CODES[$code][0] ?? $code,
                'declaration' => Montant::texte($de), 'dm' => Montant::texte($dm), 'ecart' => Montant::texte($de->minus($dm)), 'ok' => $de->isEqualTo($dm),
            ];
        }, $codes), fn ($c) => ! ($c['ok'] && Montant::de($c['dm'])->isZero())));
    }

    /** @return list<array<string, mixed>> */
    private function annexeSalaries(Entreprise $entreprise, int $annee): array
    {
        $bulletins = BulletinPaie::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('annee', $annee)
            ->where('statut', 'valide')->get()->groupBy('salarie_id');
        $salaries = Salarie::withoutGlobalScopes()->withTrashed()->whereIn('id', $bulletins->keys())->get()->keyBy('id');

        $lignes = [];
        foreach ($bulletins as $salarieId => $liste) {
            $s = $salaries->get($salarieId);
            $somme = fn (callable $f) => $liste->reduce(fn (BigDecimal $a, BulletinPaie $b) => $a->plus(Montant::de((string) $f($b))), BigDecimal::zero());
            $lignes[] = [
                'annexe' => 1, 'code' => 'A121', 'salarie_id' => $salarieId, 'nature_personne' => 'salarie',
                'type_identifiant' => $s?->cin ? 'cin' : null, 'identifiant' => $s?->cin,
                'beneficiaire' => $s ? trim("{$s->nom} {$s->prenom}") : "Salarié {$salarieId}", 'adresse' => null,
                'situation_familiale' => $s ? ($s->chef_famille ? 'chef_de_famille' : 'autre') : null, 'enfants' => $s?->enfants_charge, 'emploi' => $s?->fonction,
                'taux' => null,
                'assiette' => Montant::texte($somme(fn (BulletinPaie $b) => $b->imposable)),
                'retenue' => Montant::texte($somme(fn (BulletinPaie $b) => $b->montants['IRPP'] ?? '0')),
                'css' => Montant::texte($somme(fn (BulletinPaie $b) => $b->montants['CSS'] ?? '0')),
                'net_servi' => Montant::texte($somme(fn (BulletinPaie $b) => $b->net)),
                'manuelle' => false,
            ];
        }

        return collect($lignes)->sortBy('beneficiaire')->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function annexesRetenues(Entreprise $entreprise, int $annee): array
    {
        $rubriques = RubriqueDm::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('actif', true)->orderBy('ordre')->get();
        $retenues = $rubriques->where('type_montant', 'compte')->filter(fn (RubriqueDm $r) => $r->section === 'retenue' && $r->code_de !== null && (CodesDeclarationEmployeur::annexe($r->code_de) ?? 0) >= 2)->keyBy('id');
        if ($retenues->isEmpty()) {
            return [];
        }

        $groupes = [];
        foreach (range(1, 12) as $mois) {
            $lignes = $this->lignesDm->pour($entreprise->id, $annee, $mois, $rubriques)
                ->filter(fn ($l) => ! $l->exclue && $l->rubrique_id !== null && $retenues->has($l->rubrique_id));
            if ($lignes->isEmpty()) {
                continue;
            }
            $tiersParLigne = DB::table('lignes_ecriture')->whereIn('id', $lignes->pluck('id'))->whereNotNull('tiers_id')->pluck('tiers_id', 'id');
            $tiersParEcriture = DB::table('lignes_ecriture')->whereIn('ecriture_id', $lignes->pluck('ecriture_id'))->whereNotNull('tiers_id')
                ->orderBy('id')->get(['ecriture_id', 'tiers_id'])->unique('ecriture_id')->pluck('tiers_id', 'ecriture_id');

            foreach ($lignes as $l) {
                $tiersId = $tiersParLigne[$l->id] ?? $tiersParEcriture[$l->ecriture_id] ?? null;
                $rubrique = $retenues->get($l->rubrique_id);
                $cle = $rubrique->code_de.'|'.$rubrique->taux.'|'.($tiersId ?? '-');
                $groupes[$cle] ??= ['rubrique' => $rubrique, 'tiers_id' => $tiersId, 'retenue' => BigDecimal::zero()];
                $groupes[$cle]['retenue'] = $groupes[$cle]['retenue']->plus(Montant::de($l->montant));
            }
        }

        $tiers = Tiers::withoutGlobalScopes()->withTrashed()->whereIn('id', array_filter(array_column($groupes, 'tiers_id')))->get()->keyBy('id');

        $sortie = [];
        foreach ($groupes as $g) {
            /** @var RubriqueDm $r */
            $r = $g['rubrique'];
            $t = $g['tiers_id'] ? $tiers->get($g['tiers_id']) : null;
            $retenue = $g['retenue']->toScale(Montant::DECIMALES);
            $assiette = $r->taux !== null && BigDecimal::of($r->taux)->isPositive()
                ? $retenue->multipliedBy(100)->dividedBy(BigDecimal::of($r->taux), Montant::DECIMALES, RoundingMode::HalfUp)
                : $retenue;
            $sortie[] = [
                'annexe' => (int) CodesDeclarationEmployeur::annexe((string) $r->code_de), 'code' => $r->code_de, 'salarie_id' => null, 'tiers_id' => $t?->id,
                'nature_personne' => $t?->matricule_fiscal ? 'personne_morale' : 'personne_physique',
                'type_identifiant' => $t?->matricule_fiscal ? 'matricule_fiscal' : null, 'identifiant' => $t?->matricule_fiscal, 'beneficiaire' => $t->nom ?? 'Bénéficiaire non identifié', 'adresse' => $t?->adresse,
                'taux' => $r->taux, 'assiette' => Montant::texte($assiette), 'retenue' => Montant::texte($retenue), 'css' => '0.000',
                'net_servi' => Montant::texte($assiette->minus($retenue)), 'manuelle' => false,
            ];
        }

        return $sortie;
    }
}
