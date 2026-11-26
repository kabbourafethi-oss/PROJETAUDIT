<?php

namespace App\Domains\Core\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Notification qui respecte les préférences du destinataire (application / e-mail).
 * La classe fournit evenement() et toArray() (titre, message, lien) ; l'e-mail en est déduit.
 */
trait SelonPreferences
{
    abstract public function evenement(): string;

    /** @return array<string, mixed> */
    abstract public function toArray(object $notifiable): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return PreferencesNotifications::canaux($notifiable, $this->evenement());
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->toArray($notifiable);
        $mail = (new MailMessage)->subject((string) $d['titre'])->line((string) $d['message']);
        if (! empty($d['lien'])) {
            $mail->action('Ouvrir dans ComptaPro', rtrim((string) config('app.frontend_url', config('app.url')), '/').$d['lien']);
        }

        return $mail->salutation('— ComptaPro');
    }
}
