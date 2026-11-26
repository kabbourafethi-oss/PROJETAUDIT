<?php

namespace App\Domains\Core\Notifications;

use App\Domains\Core\Models\User;

/**
 * Configuration → Notifications : pour chaque événement, l'utilisateur choisit d'être prévenu dans
 * l'application (cloche) et / ou par e-mail. Les choix sont rangés dans users.preferences.notifications ;
 * à défaut, les valeurs par défaut de l'événement s'appliquent.
 */
final class PreferencesNotifications
{
    /** @var array<string, array{libelle: string, description: string, app: bool, email: bool, clients: bool}> */
    public const EVENEMENTS = [
        'documents_envoyes' => ['libelle' => 'Pièces reçues d’un client', 'description' => 'Un client dépose des pièces sur le portail dans un de vos dossiers.', 'app' => true, 'email' => false, 'clients' => false],
        'document_rejete' => ['libelle' => 'Pièce rejetée', 'description' => 'Le cabinet rejette une pièce que vous avez envoyée (avec le motif).', 'app' => true, 'email' => true, 'clients' => true],
        'tache_assignee' => ['libelle' => 'Tâche assignée', 'description' => 'Une tâche vous est assignée ou réassignée.', 'app' => true, 'email' => true, 'clients' => false],
        'tache_echeance' => ['libelle' => 'Échéance de tâche', 'description' => 'Rappel quotidien des tâches qui arrivent à échéance ou sont en retard.', 'app' => true, 'email' => false, 'clients' => false],
        'tache_commentaire' => ['libelle' => 'Commentaire sur une tâche', 'description' => 'Un collègue commente une tâche qui vous est assignée.', 'app' => true, 'email' => false, 'clients' => false],
    ];

    /**
     * Préférences effectives de l'utilisateur (événement → canaux).
     *
     * @return array<string, array{app: bool, email: bool}>
     */
    public static function de(User $user): array
    {
        $choix = (array) ($user->preferences['notifications'] ?? []);

        return collect(self::EVENEMENTS)->map(fn ($e, $code) => [
            'app' => (bool) ($choix[$code]['app'] ?? $e['app']),
            'email' => (bool) ($choix[$code]['email'] ?? $e['email']),
        ])->all();
    }

    /** @param array<string, array{app?: bool, email?: bool}> $choix */
    public static function enregistrer(User $user, array $choix): void
    {
        $propres = collect($choix)->only(array_keys(self::EVENEMENTS))
            ->map(fn ($c) => ['app' => (bool) ($c['app'] ?? false), 'email' => (bool) ($c['email'] ?? false)])->all();
        $user->forceFill(['preferences' => array_merge($user->preferences ?? [], ['notifications' => $propres])])->save();
    }

    /**
     * Canaux Laravel d'un événement pour un destinataire.
     *
     * @return list<string>
     */
    public static function canaux(object $notifiable, string $evenement): array
    {
        if (! $notifiable instanceof User) {
            return ['database'];
        }
        $p = self::de($notifiable)[$evenement] ?? ['app' => true, 'email' => false];

        return array_values(array_filter([$p['app'] ? 'database' : null, $p['email'] && $notifiable->email ? 'mail' : null]));
    }
}
