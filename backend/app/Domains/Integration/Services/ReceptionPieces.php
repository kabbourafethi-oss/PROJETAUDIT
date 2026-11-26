<?php

namespace App\Domains\Integration\Services;

use App\Domains\Accounting\Models\Tiers;
use App\Domains\Core\Models\Entreprise;
use App\Domains\Integration\Data\IntegrationParDefaut;
use App\Domains\Integration\Models\PieceExterne;
use App\Domains\Integration\Models\TiersExterne;
use App\Support\Montant;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Réception des pièces d'une source externe (fichier ou API) : contrôle de chaque pièce,
 * enregistrement de son tiers externe (rapproché d'un tiers du dossier par le matricule fiscal),
 * refus des doublons (même catégorie, même numéro, même tiers).
 *
 * Format d'une pièce :
 *   categorie, numero, date (AAAA-MM-JJ ou JJ/MM/AAAA), type_modele (code, facultatif), devise,
 *   tiers { identifiant, raison_sociale | nom + prenom, matricule_fiscal },
 *   montants { ht_19, tva_19, timbre, retenue, ttc… }, total_paiement (facultatif).
 */
final class ReceptionPieces
{
    /**
     * @param  list<array<string, mixed>>  $pieces
     * @return array{creees: int, doublons: list<array{ligne: int, numero: string}>, erreurs: list<array{ligne: int, numero: ?string, message: string}>}
     */
    public function recevoir(Entreprise $entreprise, array $pieces, string $source): array
    {
        $resultat = ['creees' => 0, 'doublons' => [], 'erreurs' => []];

        foreach ($pieces as $i => $brute) {
            $ligne = $i + 1;
            $numero = isset($brute['numero']) ? (string) $brute['numero'] : null;
            $erreur = $this->erreur($brute);
            if ($erreur !== null) {
                $resultat['erreurs'][] = ['ligne' => $ligne, 'numero' => $numero, 'message' => $erreur];

                continue;
            }

            $categorie = (string) $brute['categorie'];
            $tiersBrut = (array) $brute['tiers'];
            $empreinte = hash('sha256', $categorie.'|'.mb_strtoupper(trim((string) $numero)).'|'.mb_strtoupper(trim((string) $tiersBrut['identifiant'])));
            if (PieceExterne::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('empreinte', $empreinte)->exists()) {
                $resultat['doublons'][] = ['ligne' => $ligne, 'numero' => (string) $numero];

                continue;
            }

            $montants = collect((array) ($brute['montants'] ?? []))
                ->filter(fn ($v, $k) => isset(IntegrationParDefaut::TYPES_MONTANT[$k]) && $v !== null && $v !== '')
                ->map(fn ($v) => Montant::texte(self::nombre((string) $v)))
                ->filter(fn ($v) => ! Montant::de($v)->isZero())->all();

            DB::transaction(function () use ($entreprise, $brute, $categorie, $tiersBrut, $numero, $montants, $empreinte, $source) {
                $tiers = $this->tiersExterne($entreprise, $categorie, $tiersBrut);
                PieceExterne::withoutGlobalScopes()->create([
                    'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id, 'source' => $source, 'categorie' => $categorie,
                    'type_modele_code' => isset($brute['type_modele']) && $brute['type_modele'] !== '' ? mb_strtoupper((string) $brute['type_modele']) : null,
                    'numero' => trim((string) $numero), 'date' => self::date((string) $brute['date']), 'tiers_externe_id' => $tiers->id,
                    'devise' => mb_strtoupper((string) ($brute['devise'] ?? 'TND')) ?: 'TND', 'montants' => $montants,
                    'total_ttc' => $montants['ttc'] ?? '0.000',
                    'total_paiement' => Montant::texte(self::nombre((string) ($brute['total_paiement'] ?? '0'))),
                    'empreinte' => $empreinte,
                ]);
            });
            $resultat['creees']++;
        }

        return $resultat;
    }

    /** @param array<string, mixed> $p */
    private function erreur(array $p): ?string
    {
        $v = Validator::make($p, [
            'categorie' => ['required', Rule::in(array_keys(IntegrationParDefaut::CATEGORIES))],
            'numero' => ['required', 'string', 'max:50'],
            'date' => ['required', 'string'],
            'devise' => ['nullable', 'string', 'size:3'],
            'type_modele' => ['nullable', 'string', 'max:40'],
            'tiers' => ['required', 'array'],
            'tiers.identifiant' => ['required', 'string', 'max:50'],
            'tiers.raison_sociale' => ['nullable', 'string', 'max:255'],
            'tiers.nom' => ['nullable', 'string', 'max:255'],
            'tiers.prenom' => ['nullable', 'string', 'max:255'],
            'tiers.matricule_fiscal' => ['nullable', 'string', 'max:30'],
            'montants' => ['required', 'array'],
            'montants.ttc' => ['required'],
        ], [
            'montants.ttc.required' => 'Le montant TTC (ou le montant du paiement) est obligatoire.',
            'tiers.identifiant.required' => 'L’identifiant du tiers est obligatoire.',
        ]);
        if ($v->fails()) {
            return (string) $v->errors()->first();
        }
        if (self::date((string) $p['date']) === null) {
            return 'Date invalide : '.$p['date'].' (attendu AAAA-MM-JJ ou JJ/MM/AAAA).';
        }
        foreach ((array) $p['montants'] as $type => $valeur) {
            if (! isset(IntegrationParDefaut::TYPES_MONTANT[$type])) {
                return "Type de montant inconnu : {$type}.";
            }
            if ($valeur !== null && $valeur !== '' && self::nombreValide((string) $valeur) === null) {
                return "Montant invalide pour {$type} : {$valeur}.";
            }
        }

        return null;
    }

    /**
     * Tiers externe (créé ou mis à jour), rapproché d'un tiers du dossier par le matricule fiscal.
     *
     * @param  array<string, mixed>  $t
     */
    private function tiersExterne(Entreprise $entreprise, string $categorie, array $t): TiersExterne
    {
        $type = str_ends_with($categorie, '_client') ? 'client' : 'fournisseur';
        $tiers = TiersExterne::withoutGlobalScopes()->withTrashed()->firstOrNew([
            'entreprise_id' => $entreprise->id, 'type' => $type, 'identifiant' => trim((string) $t['identifiant']),
        ]);
        $tiers->fill(['cabinet_id' => $entreprise->cabinet_id] + array_filter([
            'raison_sociale' => $t['raison_sociale'] ?? null, 'nom' => $t['nom'] ?? null, 'prenom' => $t['prenom'] ?? null,
            'matricule_fiscal' => $t['matricule_fiscal'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));
        if ($tiers->trashed()) {
            $tiers->restore();
        }
        if ($tiers->tiers_id === null && $tiers->matricule_fiscal) {
            $cle = self::cleMatricule((string) $tiers->matricule_fiscal);
            $tiers->tiers_id = Tiers::withoutGlobalScopes()->where('entreprise_id', $entreprise->id)->where('type', $type)->whereNotNull('matricule_fiscal')
                ->get(['id', 'matricule_fiscal'])->first(fn (Tiers $x) => self::cleMatricule((string) $x->matricule_fiscal) === $cle)?->id;
        }
        $tiers->save();

        return $tiers;
    }

    public static function cleMatricule(string $mf): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', $mf));
    }

    public static function date(string $valeur): ?string
    {
        $valeur = trim($valeur);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $valeur);
            } catch (\Throwable) {
                continue;
            }
            if ($d !== null && $d->format($format) === $valeur) {
                return $d->toDateString();
            }
        }

        return null;
    }

    /** « 1 234,567 » / « 1234.567 » → BigDecimal ; zéro pour une valeur illisible. */
    public static function nombre(string $valeur): BigDecimal
    {
        return self::nombreValide($valeur) ?? BigDecimal::zero();
    }

    /** Montant lu, ou null si la valeur n'est pas un nombre. */
    public static function nombreValide(string $valeur): ?BigDecimal
    {
        $n = str_replace([' ', "\u{00A0}"], '', trim($valeur));
        if (str_contains($n, ',')) {
            $n = str_replace(['.', ','], ['', '.'], $n);
        }
        try {
            return BigDecimal::of($n === '' ? '0' : $n)->toScale(Montant::DECIMALES, RoundingMode::HalfUp);
        } catch (MathException) {
            return null;
        }
    }
}
