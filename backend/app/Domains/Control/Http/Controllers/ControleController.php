<?php

namespace App\Domains\Control\Http\Controllers;

use App\Domains\Control\Services\ControleGeneral;
use App\Domains\Core\Support\ComptableContext;
use App\Support\Export\Exporteur;
use App\Support\Export\Tableau;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrôle général de l'exercice du contexte : lancement, dernier résultat, historique, export.
 */
class ControleController
{
    public function __construct(
        private readonly ComptableContext $contexte,
        private readonly ControleGeneral $controle,
    ) {}

    /** Dernière exécution et historique (10 dernières). */
    public function show(): JsonResponse
    {
        $executions = $this->executions()->limit(10)->get();
        $derniere = $executions->first();

        return response()->json(['data' => [
            'controles' => collect(ControleGeneral::CONTROLES)->map(fn ($c, $code) => ['code' => $code, 'libelle' => $c[0], 'categorie' => $c[1]])->values(),
            'derniere' => $derniere ? $this->execution($derniere, true) : null,
            'historique' => $executions->map(fn ($e) => $this->execution($e, false))->values(),
        ]]);
    }

    public function executer(Request $request): JsonResponse
    {
        $exercice = $this->contexte->exercice();
        $resultats = $this->controle->executer($exercice);
        DB::table('controles_executions')->insert([
            'cabinet_id' => $exercice->cabinet_id, 'entreprise_id' => $exercice->entreprise_id, 'exercice_id' => $exercice->id,
            'user_id' => $request->user()?->getKey(),
            'nb_erreurs' => count(array_filter($resultats, fn ($r) => $r['statut'] === 'erreur')),
            'nb_alertes' => count(array_filter($resultats, fn ($r) => $r['statut'] === 'alerte')),
            'resultats' => json_encode($resultats, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->show();
    }

    public function export(Request $request, Exporteur $exporteur): Response
    {
        $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]]);
        $derniere = $this->executions()->first();
        abort_if($derniere === null, 404, 'Aucun contrôle lancé sur cet exercice.');
        $libelles = ['ok' => 'Conforme', 'alerte' => 'Alerte', 'erreur' => 'Erreur'];

        $lignes = [];
        foreach (json_decode((string) $derniere->resultats, true) as $r) {
            $lignes[] = ['categorie' => $r['categorie'], 'controle' => $r['libelle'], 'statut' => $libelles[$r['statut']] ?? $r['statut'], 'message' => $r['message'], '_style' => 'total'];
            foreach ($r['details'] as $d) {
                $lignes[] = ['categorie' => '', 'controle' => '   '.$d['libelle'], 'statut' => '', 'message' => trim(($d['valeur'] ?? '').' '.($d['montant'] ?? ''))];
            }
        }
        $exercice = $this->contexte->exercice();

        return $exporteur->telecharger(new Tableau(
            'Contrôle général',
            $this->contexte->entreprise()->raison_sociale." — exercice {$exercice->code} — ".Carbon::parse($derniere->created_at)->format('d/m/Y H:i'),
            [['cle' => 'categorie', 'libelle' => 'Catégorie'], ['cle' => 'controle', 'libelle' => 'Contrôle'], ['cle' => 'statut', 'libelle' => 'Résultat'], ['cle' => 'message', 'libelle' => 'Détail']],
            $lignes, null, true,
        ), (string) $request->input('format'));
    }

    private function executions(): Builder
    {
        return DB::table('controles_executions as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.entreprise_id', $this->contexte->entreprise()->id)->where('c.exercice_id', $this->contexte->exercice()->id)
            ->orderByDesc('c.id')->select('c.*', 'u.name as auteur');
    }

    /** @return array<string, mixed> */
    private function execution(\stdClass $e, bool $avecResultats): array
    {
        return [
            'id' => $e->id, 'date' => Carbon::parse($e->created_at)->toIso8601String(), 'auteur' => $e->auteur,
            'nb_erreurs' => (int) $e->nb_erreurs, 'nb_alertes' => (int) $e->nb_alertes,
        ] + ($avecResultats ? ['resultats' => json_decode((string) $e->resultats, true)] : []);
    }
}
