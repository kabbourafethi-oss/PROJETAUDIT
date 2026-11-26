<?php

namespace App\Domains\Taches\Actions;

use App\Domains\Core\Models\Entreprise;
use App\Domains\Core\Models\Exercice;
use App\Domains\Core\Models\User;
use App\Domains\Taches\Models\Tache;
use App\Domains\Taches\Notifications\NotificationTache;

/**
 * Crée une tâche par anomalie du dernier contrôle général (erreur → priorité haute, alerte → normale),
 * assignée au responsable du dossier (à défaut, à l'auteur), échéance à 7 jours.
 * Une anomalie qui a déjà une tâche ouverte n'en crée pas de nouvelle.
 */
final class CreerTachesControle
{
    /**
     * @param  list<array{code: string, libelle: string, statut: string, message: string, details: list<array<string, mixed>>, lien: ?string}>  $resultats
     * @return array{creees: int, existantes: int}
     */
    public function executer(Entreprise $entreprise, Exercice $exercice, array $resultats, User $auteur): array
    {
        $creees = 0;
        $existantes = 0;
        $assignee = $entreprise->responsable_id ?: $auteur->id;

        foreach ($resultats as $r) {
            if ($r['statut'] === 'ok') {
                continue;
            }
            $cle = "controle:{$exercice->id}:{$r['code']}";
            if (Tache::withoutGlobalScopes()->where('cabinet_id', $entreprise->cabinet_id)->where('cle_origine', $cle)->whereIn('statut', Tache::OUVERTS)->exists()) {
                $existantes++;

                continue;
            }
            $details = collect($r['details'])->take(10)->map(fn ($d) => '• '.$d['libelle'].(isset($d['montant']) ? ' : '.$d['montant'] : '').(isset($d['valeur']) ? ' ('.$d['valeur'].')' : ''))->implode("\n");
            $tache = Tache::withoutGlobalScopes()->create([
                'cabinet_id' => $entreprise->cabinet_id, 'entreprise_id' => $entreprise->id,
                'titre' => mb_substr("Contrôle {$exercice->code} — {$r['libelle']}", 0, 255),
                'description' => trim($r['message']."\n".$details),
                'assignee_id' => $assignee, 'cree_par' => $auteur->id, 'echeance' => now()->addDays(7)->toDateString(),
                'priorite' => $r['statut'] === 'erreur' ? 'haute' : 'normale', 'origine' => 'controle', 'cle_origine' => $cle, 'lien' => $r['lien'],
            ]);
            if ($assignee !== $auteur->id) {
                $tache->load('entreprise')->assignee?->notify(NotificationTache::assignee($tache, $auteur->name));
            }
            $creees++;
        }

        return ['creees' => $creees, 'existantes' => $existantes];
    }
}
