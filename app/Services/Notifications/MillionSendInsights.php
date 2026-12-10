<?php

namespace App\Services\Notifications;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Reads MillionSend's content check of one sent email: `GET /emails/{id}/insights`. MillionSend scores every email
 * (0–10, one decimal) when it sends it and flags one that looks like a promotion. The call uses the key of the team
 * the guest mailer sends with. See docs/38-guest-emails/08-deliverability.md#the-score.
 */
class MillionSendInsights
{
    /**
     * Whether guest mail goes through MillionSend, so its emails have insights to read.
     */
    public function isAvailable(): bool
    {
        return filled(config('services.millionsend.base_url')) && filled($this->apiKey());
    }

    /**
     * The email's score and whether it looks like a promotion.
     *
     * @return array{score: string, marketing: bool}
     *
     * @throws RequestException When MillionSend does not answer with the insights, so the job tries again.
     */
    public function for(string $providerMessageId): array
    {
        $response = Http::withToken((string) $this->apiKey())
            ->acceptJson()
            ->timeout(15)
            ->get(rtrim((string) config('services.millionsend.base_url'), '/').'/emails/'.rawurlencode($providerMessageId).'/insights')
            ->throw();

        return [
            'score' => number_format((float) $response->json('score'), 1, '.', ''),
            'marketing' => (bool) $response->json('marketing'),
        ];
    }

    /**
     * The key of the guest mailer, with the same fallback to the app team key as the mail transport.
     */
    private function apiKey(): ?string
    {
        $mailer = config('mail.mailers.'.config('mail.guest_mailer'));

        if (! is_array($mailer) || ($mailer['transport'] ?? null) !== 'millionsend') {
            return null;
        }

        $key = array_key_exists('api_key', $mailer) ? $mailer['api_key'] : config('services.millionsend.api_key');

        return is_string($key) && $key !== '' ? $key : null;
    }
}
