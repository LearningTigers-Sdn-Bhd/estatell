<?php

namespace App\Services\Channels;

/**
 * One contract of one hotel at an OTA that connects by contract (Hotelbeds). The contract and office
 * numbers keep the type the provider gave them, because they go back to it in the connection settings.
 */
final readonly class ChannelContract
{
    public function __construct(
        public string $hotelName,
        public string $contractName,
        public string $hotelCode,
        public string|int $contractSequence,
        public string|int $incomingOfficeCode,
    ) {}
}
