<?php

namespace App\Console\Commands;

use App\Actions\Channels\TurnOffChannelBookingEmails;
use App\Models\ChannelConnection;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('channels:turn-off-booking-emails {--dry-run : List the connections that have booking emails on, change nothing}')]
#[Description('Turn off the booking emails the Channel Manager sends to properties, on every OTA connection that still has them on')]
class TurnOffChannelBookingEmailsCommand extends Command
{
    public function handle(TurnOffChannelBookingEmails $turnOff): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $connections = ChannelConnection::query()->with(['otaChannel', 'channelProperty.property'])->whereNotNull('external_channel_id')->orderBy('id')->get();
        $rows = [];
        $failed = 0;

        foreach ($connections as $connection) {
            $result = $turnOff($connection, $dryRun);

            if ($result === null) {
                continue;
            }

            $property = $connection->channelProperty->property;
            $rows[] = [$property->code, $property->name, $connection->otaChannel->name, $result->message];
            $failed += $result->ok ? 0 : 1;
        }

        if ($rows !== []) {
            $this->table(['Property', 'Name', 'OTA', 'Result'], $rows);
        }

        $found = count($rows) - $failed;
        $this->info("Checked {$connections->count()} connections. ".($dryRun ? "Emails are on for {$found}. Dry run: nothing was changed." : "Turned emails off for {$found}."));

        if ($failed > 0) {
            $this->error("{$failed} failed. Run the command again, or turn them off by hand.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
