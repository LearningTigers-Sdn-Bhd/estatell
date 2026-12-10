<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Accepts a MillionSend webhook only when it carries a valid Standard Webhooks signature: base64 HMAC-SHA256 of
 * `<id>.<timestamp>.<raw body>`, keyed with the base64 part of the `whsec_` secret. The header holds one or more
 * space-separated `v1,<signature>` values (more than one while the key rotates), and any match passes. A timestamp
 * more than five minutes off is a replay. Two teams post here, the app team and the Estatell Guests team, each with its own
 * secret, and a signature from either passes. With no secret set, every webhook is refused.
 */
class VerifyMillionSendSignature
{
    private const int TOLERANCE_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('webhook-id');
        $timestamp = (string) $request->header('webhook-timestamp');

        if ($id === '' || ! ctype_digit($timestamp) || abs(now()->getTimestamp() - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            abort(401);
        }

        $signatures = array_map(fn (string $signature): string => str_starts_with($signature, 'v1,') ? substr($signature, 3) : '', explode(' ', trim((string) $request->header('webhook-signature'))));
        $signed = $id.'.'.$timestamp.'.'.$request->getContent();

        abort_unless(array_any($this->keys(), function (string $key) use ($signed, $signatures): bool {
            $expected = base64_encode(hash_hmac('sha256', $signed, $key, true));

            return array_any($signatures, fn (string $signature): bool => $signature !== '' && hash_equals($expected, $signature));
        }), 401);

        return $next($request);
    }

    /**
     * The signing keys of both teams, skipping a secret that is not set or not valid base64.
     *
     * @return array<int, string>
     */
    private function keys(): array
    {
        $secrets = [config('services.millionsend.webhook_secret'), config('services.millionsend.guests_webhook_secret')];

        return array_values(array_filter(array_map(function (mixed $secret): string {
            $secret = (string) $secret;
            $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);

            return $key === false ? '' : $key;
        }, $secrets), fn (string $key): bool => $key !== ''));
    }
}
