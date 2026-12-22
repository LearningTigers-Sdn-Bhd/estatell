<?php

namespace App\Services\Channels;

/**
 * The outcome of reading the contracts of an OTA login. `contracts` is empty unless the result is ok.
 */
final readonly class ChannelContractList
{
    /**
     * @param  list<ChannelContract>  $contracts
     */
    public function __construct(public ChannelActionResult $result, public array $contracts = []) {}
}
