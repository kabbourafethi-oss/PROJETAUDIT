<?php

namespace App\Domains\Documents\Notifications;

use App\Domains\Core\Notifications\SelonPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Pour l'expéditeur : une pièce qu'il a envoyée a été rejetée par le cabinet. */
class DocumentRejete extends Notification
{
    use Queueable, SelonPreferences;

    public function evenement(): string
    {
        return 'document_rejete';
    }

    public function __construct(
        public readonly int $entrepriseId,
        public readonly string $numero,
        public readonly string $nomFichier,
        public readonly string $motif,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'categorie' => 'document_rejete',
            'titre' => "Pièce {$this->numero} rejetée",
            'message' => "« {$this->nomFichier} » : {$this->motif}",
            'entreprise_id' => $this->entrepriseId,
            'lien' => '/',
        ];
    }
}
