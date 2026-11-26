<?php

namespace App\Domains\Taches\Notifications;

use App\Domains\Core\Notifications\SelonPreferences;
use App\Domains\Taches\Models\Tache;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notification sur une tâche : assignation, rappel d'échéance, nouveau commentaire.
 * Les canaux suivent les préférences du destinataire (Configuration → Notifications).
 */
class NotificationTache extends Notification
{
    use Queueable, SelonPreferences;

    /** @param 'tache_assignee'|'tache_echeance'|'tache_commentaire' $evenement */
    public function __construct(
        private readonly string $evenement,
        public readonly int $tacheId,
        private readonly string $titre,
        private readonly string $message,
    ) {}

    public function evenement(): string
    {
        return $this->evenement;
    }

    public static function assignee(Tache $t, string $par): self
    {
        $echeance = $t->echeance ? ' — échéance le '.$t->echeance->format('d/m/Y') : '';

        return new self('tache_assignee', $t->id, 'Tâche assignée : '.$t->titre, "{$par} vous a assigné cette tâche{$echeance}.");
    }

    public static function echeance(Tache $t): self
    {
        $retard = $t->echeance !== null && $t->echeance->isPast() && ! $t->echeance->isToday();

        return new self('tache_echeance', $t->id, ($retard ? 'Tâche en retard : ' : 'Tâche à échéance aujourd’hui : ').$t->titre,
            'Échéance du '.$t->echeance?->format('d/m/Y').($t->entreprise ? ' — dossier '.$t->entreprise->raison_sociale : '').'.');
    }

    public static function commentaire(Tache $t, string $auteur, string $texte): self
    {
        return new self('tache_commentaire', $t->id, "Commentaire de {$auteur} : ".$t->titre, mb_substr($texte, 0, 200));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['categorie' => $this->evenement, 'titre' => $this->titre, 'message' => $this->message, 'tache_id' => $this->tacheId, 'lien' => '/taches?tache='.$this->tacheId];
    }
}
