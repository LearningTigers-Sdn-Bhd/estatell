<?php

namespace App\Services\Channels;

use App\Enums\ChannelProvider;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Illuminate\Support\Facades\Cache;

/**
 * The OTAs the Connect and Map pages can connect: those the channel manager maps by room, rate and guests, and that
 * know the hotel by an ID, plus those that connect by contract (Hotelbeds), which the channel manager supports but leaves
 * out of its list. OTAs connected in another way (Airbnb's sign-in, Google, car hire) are left out.
 */
class ChannelAdapterCatalogue
{
    private const MAPPING_MODE = 'room_rate_multioccupancy';

    private const KEEP_SECONDS = 86400;

    public function __construct(private ChannelDriverManager $drivers) {}

    /**
     * Sorted by name. Empty when the channel manager cannot be read.
     *
     * @return list<array{value: string, label: string}>
     */
    public function options(): array
    {
        $options = Cache::remember('channel-adapters', self::KEEP_SECONDS, $this->read(...)) ?? [];

        if ($options === []) {
            return [];
        }

        foreach (array_diff(ChannelContractSettings::ADAPTERS, array_column($options, 'value')) as $code) {
            $options[] = ['value' => $code, 'label' => $code];
        }

        usort($options, fn (array $a, array $b): int => strcasecmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * In the order of the channel manager. Null when it cannot be read or lists nothing, so the next call tries again.
     *
     * @return list<array{value: string, label: string}>|null
     */
    private function read(): ?array
    {
        try {
            $adapters = $this->drivers->forProvider(ChannelProvider::Channex)->adapters();
        } catch (ChannexRetryLater|ChannexRequestFailed) {
            return null;
        }

        $options = array_map(
            fn (array $adapter): array => ['value' => (string) $adapter['code'], 'label' => (string) ($adapter['title'] ?? $adapter['code'])],
            array_values(array_filter($adapters, $this->isSupported(...))),
        );

        return $options === [] ? null : $options;
    }

    /**
     * @param  array<string, mixed>  $adapter
     */
    private function isSupported(array $adapter): bool
    {
        return filled($adapter['code'] ?? null)
            && ($adapter['mapping_mode'] ?? null) === self::MAPPING_MODE
            && array_intersect(array_keys($adapter['params'] ?? []), ChannelHotelId::KEYS) !== [];
    }
}
