<?php

namespace App\Domains\Documents\Notifications;

use App\Domains\Core\Notifications\SelonPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Pour le cabinet : un client a envoyé des pièces dans un dossier. */
class DocumentsEnvoyes extends Notification
{
    use Queueable, SelonPreferences;

    public function evenement(): string
    {
        return 'documents_envoyes';
    }

    /** @param list<string> $numeros */
    public function __construct(
        public readonly int $entrepriseId,
        public readonly string $dossier,
        public readonly string $expediteur,
        public readonly array $numeros,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $n = count($this->numeros);

        return [
            'categorie' => 'documents_envoyes',
            'titre' => "{$n} pièce(s) reçue(s) — {$this->dossier}",
            'message' => "{$this->expediteur} a envoyé {$n} pièce(s) : ".implode(', ', array_slice($this->numeros, 0, 5)).($n > 5 ? '…' : '').'.',
            'entreprise_id' => $this->entrepriseId,
            'lien' => '/comptabilite/traitement-document',
        ];
    }
}
