<?php

namespace App\Console\Commands;

use App\Actions\Rates\SendMarketDateReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('market-calendar:send-reminders')]
#[Description('Remind properties to check their rates for events coming up in their state')]
class SendMarketDateRemindersCommand extends Command
{
    public function handle(SendMarketDateReminders $sendReminders): int
    {
        $this->info(__(':count reminders sent.', ['count' => $sendReminders()]));

        return self::SUCCESS;
    }
}
