<?php

namespace App\Console\Commands;

use App\Actions\Notifications\SendGuestEmailReminders;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('guest-emails:send-reminders')]
#[Description('Email guests the Payment reminder and Pre-arrival information that are due')]
class SendGuestEmailRemindersCommand extends Command
{
    public function handle(SendGuestEmailReminders $send): int
    {
        $this->info(__(':count reminder emails sent.', ['count' => $send()]));

        return self::SUCCESS;
    }
}
