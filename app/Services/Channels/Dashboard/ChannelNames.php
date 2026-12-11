<?php

namespace App\Services\Channels\Dashboard;

use App\Models\OtaChannel;

/**
 * The names staff know the OTAs by. A booking message names its OTA by the adapter code, for example `CTrip`.
 */
class ChannelNames
{
    /**
     * @return array<string, string> The name by the code a booking message uses.
     */
    public function byCode(): array
    {
        return OtaChannel::query()->whereNotNull('channex_code')->pluck('name', 'channex_code')->all();
    }
}
