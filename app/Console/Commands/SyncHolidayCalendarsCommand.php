<?php

namespace App\Console\Commands;

use App\Actions\Rates\SyncHolidayCalendars;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('market-calendar:sync')]
#[Description('Fill the Malaysian public and school holiday calendars from the holiday feed')]
class SyncHolidayCalendarsCommand extends Command
{
    public function handle(SyncHolidayCalendars $sync): int
    {
        $this->info(__(':count calendar years saved.', ['count' => $sync()]));

        return self::SUCCESS;
    }
}
