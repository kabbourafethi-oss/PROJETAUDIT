<?php

namespace App\Domains\Payroll\Http\Controllers;

use App\Domains\Core\Support\ComptableContext;
use App\Domains\Payroll\Models\Salarie;
use App\Support\Fichiers\LecteurTableur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Import des salariés depuis un fichier Excel / CSV (une ligne par salarié, en-têtes reconnus
 * par leur nom). Tout ou rien : si une ligne est invalide, rien n'est importé et le rapport
 * détaille les erreurs. « simuler=1 » contrôle le fichier sans rien créer.
 */
class ImportSalariesController
{
    /** Champ → noms d'en-tête acceptés (comparés sans accents ni casse). */
    private const COLONNES = [
        'matricule' => ['matricule'],
        'nom' => ['nom'],
        'prenom' => ['prenom'],
        'cin' => ['cin'],
        'date_naissance' => ['date naissance', 'date de naissance'],
        'matricule_cnss' => ['matricule cnss', 'cnss'],
        'date_embauche' => ['date embauche', "date d'embauche"],
        'fonction' => ['fonction'],
        'qualification' => ['qualification'],
        'departement' => ['departement'],
        'type_contrat' => ['contrat', 'type contrat', 'type de contrat'],
        'salaire_base' => ['salaire', 'salaire base', 'salaire de base'],
        'chef_famille' => ['chef de famille', 'chef famille'],
        'enfants_charge' => ['enfants', 'enfants a charge'],
        'rib' => ['rib'],
        'banque' => ['banque'],
    ];

    public function __construct(private readonly ComptableContext $contexte) {}

    public function importer(Request $request): JsonResponse
    {
        Gate::authorize('ecrire-dossier');
        $request->validate(['fichier' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'], 'simuler' => ['nullable', 'boolean']]);

        $fichier = $request->file('fichier');
        $extension = strtolower((string) $fichier->getClientOriginalExtension());
        try {
            ['entetes' => $entetes, 'lignes' => $lignes] = LecteurTableur::lire((string) $fichier->getRealPath(), $extension === 'xlsx' ? 'xlsx' : 'csv', $extension === 'xlsx' ? null : ';');
        } catch (Throwable $e) {
            return response()->json(['message' => 'Fichier illisible : '.$e->getMessage()], 422);
        }

        $normaliser = fn (string $t) => Str::of($t)->ascii()->lower()->replace(['_', '-'], ' ')->squish()->toString();
        $index = [];
        foreach ($entetes as $i => $e) {
            foreach (self::COLONNES as $champ => $noms) {
                if (in_array($normaliser((string) $e), $noms, true)) {
                    $index[$champ] = $i;
                }
            }
        }
        $manquantes = array_values(array_diff(['matricule', 'nom', 'prenom', 'date_embauche', 'salaire_base'], array_keys($index)));
        if ($manquantes !== []) {
            return response()->json(['message' => 'Colonnes obligatoires absentes : '.implode(', ', $manquantes).'.', 'errors' => ['fichier' => ['Colonnes manquantes.']]], 422);
        }

        $entreprise = $this->contexte->entreprise();
        $existants = Salarie::duDossier($entreprise->id)->withTrashed()->pluck('matricule')->map(fn ($m) => strtoupper((string) $m))->all();
        $vus = [];
        $erreurs = [];
        $aCreer = [];

        foreach ($lignes as $n => $brute) {
            $ligne = $n + 2;
            $v = [];
            foreach ($index as $champ => $i) {
                $v[$champ] = trim((string) ($brute[$i] ?? ''));
            }
            if (implode('', $v) === '') {
                continue;
            }
            foreach (['date_embauche', 'date_naissance'] as $d) {
                if (! empty($v[$d])) {
                    $v[$d] = $this->date($v[$d]) ?? $v[$d];
                }
            }
            $v['salaire_base'] = str_replace([' ', ','], ['', '.'], $v['salaire_base'] ?? '');
            $v['chef_famille'] = in_array($normaliser($v['chef_famille'] ?? ''), ['oui', 'o', '1', 'x', 'vrai'], true);
            $v['enfants_charge'] = ($v['enfants_charge'] ?? '') === '' ? 0 : $v['enfants_charge'];
            $v['matricule'] = strtoupper($v['matricule'] ?? '');

            $validateur = Validator::make($v, [
                'matricule' => ['required', 'max:20'],
                'nom' => ['required', 'max:255'],
                'prenom' => ['required', 'max:255'],
                'cin' => ['nullable', 'regex:/^\d{8}$/'],
                'date_naissance' => ['nullable', 'date'],
                'date_embauche' => ['required', 'date'],
                'salaire_base' => ['required', 'numeric', 'min:0'],
                'enfants_charge' => ['integer', 'min:0', 'max:20'],
                'rib' => ['nullable', 'regex:/^\d{20}$/'],
            ]);
            foreach ($validateur->errors()->all() as $message) {
                $erreurs[] = ['ligne' => $ligne, 'message' => $message];
            }
            if (in_array($v['matricule'], $existants, true) || in_array($v['matricule'], $vus, true)) {
                $erreurs[] = ['ligne' => $ligne, 'message' => "Le matricule {$v['matricule']} existe déjà."];
            }
            $vus[] = $v['matricule'];
            $aCreer[] = array_filter($v, fn ($x) => $x !== '') + ['regime' => 'CNSS_RG', 'type_paie' => 'mensuelle'];
        }

        if ($erreurs !== [] || $request->boolean('simuler')) {
            return response()->json(['data' => ['valides' => count($aCreer) - count(array_unique(array_column($erreurs, 'ligne'))), 'erreurs' => $erreurs, 'importes' => 0, 'apercu' => array_slice($aCreer, 0, 20)]], $erreurs === [] ? 200 : 422);
        }

        DB::transaction(function () use ($aCreer, $entreprise) {
            foreach ($aCreer as $s) {
                Salarie::create($s + ['entreprise_id' => $entreprise->id]);
            }
        });

        return response()->json(['data' => ['valides' => count($aCreer), 'erreurs' => [], 'importes' => count($aCreer)]], 201);
    }

    /** JJ/MM/AAAA, JJ-MM-AAAA ou AAAA-MM-JJ → AAAA-MM-JJ. */
    private function date(string $v): ?string
    {
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d'] as $f) {
            try {
                $d = Carbon::createFromFormat('!'.$f, $v);
                if ($d !== null && $d->format($f) === $v) {
                    return $d->toDateString();
                }
            } catch (Throwable) {
                // format suivant
            }
        }

        return null;
    }
}
