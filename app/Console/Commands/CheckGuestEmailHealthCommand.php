<?php

namespace App\Console\Commands;

use App\Actions\Notifications\CheckGuestEmailHealth;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('guest-emails:check-health')]
#[Description('Warn properties whose guest emails bounced, got spam reports or looked like promotions this week')]
class CheckGuestEmailHealthCommand extends Command
{
    public function handle(CheckGuestEmailHealth $check): int
    {
        $this->info(__(':count properties warned.', ['count' => $check()]));

        return self::SUCCESS;
    }
}
