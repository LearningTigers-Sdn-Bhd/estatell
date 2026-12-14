<?php

namespace App\Services\Channels;

use App\Enums\ChannelProvider;
use App\Models\ChannelConnection;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;

/**
 * Asks the channel manager what still blocks an OTA connection from starting, such as a missing property field. It
 * writes nothing.
 */
class ChannelReadinessCheck
{
    public function __construct(private ChannelDriverManager $drivers) {}

    public function __invoke(ChannelConnection $connection): ChannelActionResult
    {
        $name = $connection->otaChannel->name;

        try {
            $problems = $this->drivers->forProvider(ChannelProvider::Channex)->readiness((string) $connection->external_channel_id);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('The Channel Manager could not check :channel.', ['channel' => $name]));
        }

        if ($problems === []) {
            return ChannelActionResult::ok(__(':channel is ready to activate.', ['channel' => $name]));
        }

        return ChannelActionResult::failed(__(':channel is not ready: :problems.', [
            'channel' => $name,
            'problems' => implode('; ', array_map($this->describe(...), $problems)),
        ]));
    }

    /**
     * One problem in words, such as "Property latitude: Required property field" or "Channel mapping: required".
     *
     * @param  array<string, mixed>  $problem
     */
    private function describe(array $problem): string
    {
        $subject = trim(implode(' ', array_filter([
            is_string($problem['entity'] ?? null) ? $problem['entity'] : null,
            ...array_map(
                fn (string $key): ?string => is_string($problem[$key] ?? null) ? mb_strtolower(str_replace('_', ' ', $problem[$key])) : null,
                ['field', 'relation'],
            ),
        ])));
        $title = is_string($problem['title'] ?? null) ? $problem['title'] : (is_string($problem['error_code'] ?? null) ? str_replace('_', ' ', $problem['error_code']) : __('not ready'));

        return $subject === '' ? $title : "{$subject}: {$title}";
    }
}
