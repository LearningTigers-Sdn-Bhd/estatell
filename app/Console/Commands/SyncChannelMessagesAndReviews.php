<?php

namespace App\Console\Commands;

use App\Actions\Channels\SyncChannelMessages;
use App\Actions\Channels\SyncChannelReviews;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('channels:sync-messages {--reviews : Read the newest reviews too}')]
#[Description('Read new OTA guest messages (and with --reviews, reviews) from the Channel Manager, as a fallback for missed webhooks')]
class SyncChannelMessagesAndReviews extends Command
{
    public function handle(SyncChannelMessages $messages, SyncChannelReviews $reviews): int
    {
        try {
            $this->info("Saved {$messages()} new messages.");

            if ($this->option('reviews')) {
                $this->info("Saved {$reviews()} reviews.");
            }
        } catch (ChannexRetryLater $exception) {
            $this->warn($exception->getMessage());
        } catch (ChannexRequestFailed $exception) {
            report($exception);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
