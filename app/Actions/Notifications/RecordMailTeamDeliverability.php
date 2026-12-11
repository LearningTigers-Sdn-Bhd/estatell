<?php

namespace App\Actions\Notifications;

use App\Enums\MailDeliverabilityEvent;
use App\Enums\MailTeam;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\MailTeamDeliverabilityAlert;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Take MillionSend's `deliverability.warning` or `deliverability.paused` for a team and tell every active platform
 * admin. A pause is recorded on `platform_settings` for the admin banner; a repeat pause while one is recorded tells
 * no one. A webhook delivered twice (same webhook id) is acted on once, so a late redelivery of a pause does not bring
 * back a banner an admin cleared. Returns whether admins were told.
 * See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
class RecordMailTeamDeliverability
{
    /** How long a webhook id is remembered, so a redelivered webhook is not acted on twice. */
    private const int SEEN_HOURS = 24;

    /**
     * @param  array<string, mixed>  $data  The webhook's `data`: `metric`, `rate`, `limit`, `window_days`, `dashboard_url`.
     */
    public function __invoke(MailTeam $team, MailDeliverabilityEvent $event, array $data, string $webhookId): bool
    {
        if (! Cache::add('millionsend:deliverability:'.$webhookId, true, now()->addHours(self::SEEN_HOURS))) {
            return false;
        }

        if ($event === MailDeliverabilityEvent::Paused) {
            $recorded = PlatformSetting::query()
                ->whereKey(1)
                ->whereNull($team->pausedColumn())
                ->update([$team->pausedColumn() => now()]);

            if ($recorded === 0) {
                return false;
            }

            Cache::forget(PlatformSettings::CACHE_KEY);
        }

        $admins = User::query()->where('is_admin', true)->whereNull('deactivated_at')->get();

        Notification::send($admins, new MailTeamDeliverabilityAlert(
            $team,
            $event,
            is_string($data['metric'] ?? null) ? $data['metric'] : null,
            is_numeric($data['rate'] ?? null) ? (string) $data['rate'] : null,
            is_numeric($data['limit'] ?? null) ? (string) $data['limit'] : null,
            is_numeric($data['window_days'] ?? null) ? (int) $data['window_days'] : null,
            is_string($data['dashboard_url'] ?? null) && str_starts_with($data['dashboard_url'], 'https://') ? $data['dashboard_url'] : null,
        ));

        return true;
    }
}
