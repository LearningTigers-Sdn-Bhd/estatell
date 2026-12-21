<?php

namespace App\Actions\Channels;

use App\Models\OtaChannel;
use RuntimeException;
use Throwable;

/**
 * The channel itself is saved, but its logo could not be stored or removed. The logo the channel had before is kept. The
 * controller tells the admin, so they do not add the channel again.
 */
class OtaChannelLogoFailedException extends RuntimeException
{
    public function __construct(public readonly OtaChannel $channel, Throwable $previous)
    {
        parent::__construct("The logo of OTA channel {$channel->id} could not be saved.", previous: $previous);
    }
}
