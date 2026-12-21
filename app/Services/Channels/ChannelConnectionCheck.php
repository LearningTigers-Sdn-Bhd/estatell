<?php

namespace App\Services\Channels;

/**
 * The outcome of checking the settings of a new OTA connection. `settings` is what Channex will take, and `secrets` names the settings that
 * are the OTA's key or password.
 */
final readonly class ChannelConnectionCheck
{
    /**
     * @param  array<string, mixed>  $settings
     * @param  list<string>  $secrets
     */
    public function __construct(public ChannelActionResult $result, public array $settings = [], public array $secrets = []) {}
}
