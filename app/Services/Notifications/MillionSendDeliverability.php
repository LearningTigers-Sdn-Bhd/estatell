<?php

namespace App\Services\Notifications;

use App\Data\Platform\GuestEmailTeamData;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads the guest team's score from MillionSend: `GET /deliverability`, over the last 30 days. Cached for 15 minutes.
 * It only shows the status; MillionSend's webhooks notify admins. See
 * docs/38-guest-emails/08-deliverability.md#for-platform-admins.
 */
class MillionSendDeliverability
{
    public const string CACHE_KEY = 'millionsend:guest-team-deliverability';

    public const int CACHE_MINUTES = 15;

    public function __construct(private MillionSendInsights $insights) {}

    /**
     * The team card, or null while guest mail does not go through MillionSend (local, tests). A failed call is not
     * cached, so the next page load tries again.
     */
    public function forGuestTeam(): ?GuestEmailTeamData
    {
        if (! $this->insights->isAvailable()) {
            return null;
        }

        $cached = Cache::get(self::CACHE_KEY);

        if (is_array($cached)) {
            return GuestEmailTeamData::fromResponse($cached['response'], $cached['checked_at']);
        }

        try {
            $response = Http::withToken((string) $this->insights->apiKey())
                ->acceptJson()
                ->timeout(10)
                ->get(rtrim((string) config('services.millionsend.base_url'), '/').'/deliverability')
                ->throw()
                ->json();
        } catch (ConnectionException|RequestException) {
            return GuestEmailTeamData::unavailable();
        }

        if (! is_array($response)) {
            return GuestEmailTeamData::unavailable();
        }

        $checkedAt = now()->toIso8601String();
        Cache::put(self::CACHE_KEY, ['response' => $response, 'checked_at' => $checkedAt], now()->addMinutes(self::CACHE_MINUTES));

        return GuestEmailTeamData::fromResponse($response, $checkedAt);
    }
}
