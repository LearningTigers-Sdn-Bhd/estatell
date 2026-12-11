<?php

namespace App\Enums;

/**
 * The two MillionSend teams Estatell sends through. Each signs its webhooks with its own secret, so the secret that
 * matches tells which team an event is about. See docs/04-notifications/03-mail-log.md#two-teams.
 */
enum MailTeam: string
{
    case App = 'app';
    case Guests = 'guests';

    public function label(): string
    {
        return match ($this) {
            self::App => __('App mail'),
            self::Guests => __('Guest mail'),
        };
    }

    /**
     * What stops while the team is paused.
     */
    public function pausedEffect(): string
    {
        return match ($this) {
            self::App => __('Staff and system emails (password resets, night audit) fail until MillionSend reinstates the team.'),
            self::Guests => __('Guest emails (booking confirmations, reminders) fail until MillionSend reinstates the team.'),
        };
    }

    /**
     * The `platform_settings` column that holds when MillionSend paused the team.
     */
    public function pausedColumn(): string
    {
        return match ($this) {
            self::App => 'app_mail_paused_at',
            self::Guests => 'guest_mail_paused_at',
        };
    }

    /**
     * The config key of the team's webhook signing secret.
     */
    public function webhookSecretConfig(): string
    {
        return match ($this) {
            self::App => 'services.millionsend.webhook_secret',
            self::Guests => 'services.millionsend.guests_webhook_secret',
        };
    }
}
