<?php

namespace App\Data\Channels;

use App\Services\Channels\ChannelContract;
use Spatie\LaravelData\Data;

/**
 * One contract the admin can choose on the Connect page. The codes go back unchanged as connection settings.
 */
class ChannelContractData extends Data
{
    public function __construct(
        public string $hotelName,
        public string $contractName,
        public string $hotelCode,
        public string|int $contractSequence,
        public string|int $incomingOfficeCode,
    ) {}

    public static function fromContract(ChannelContract $contract): self
    {
        return new self($contract->hotelName, $contract->contractName, $contract->hotelCode, $contract->contractSequence, $contract->incomingOfficeCode);
    }
}
