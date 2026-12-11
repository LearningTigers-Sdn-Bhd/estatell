<?php

namespace App\Console\Commands;

use App\Actions\Channels\CheckChannelConnections;
use App\Features\ChannelManager;
use App\Models\ChannelProperty;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Laravel\Pennant\Feature;

#[Signature('channels:check-connections')]
#[Description('Compare the OTA connections with the Channel Manager and open an alert for each that is gone, switched off or about to be deleted')]
class CheckChannelConnectionsCommand extends Command
{
    public function handle(CheckChannelConnections $check): int
    {
        $problems = 0;

        foreach (ChannelProperty::query()->with('property')->orderBy('id')->get() as $channelProperty) {
            if (Feature::for($channelProperty->property)->active(ChannelManager::class)) {
                $problems += $check($channelProperty) ?? 0;
            }
        }

        $this->info("Found {$problems} problems.");

        return self::SUCCESS;
    }
}
