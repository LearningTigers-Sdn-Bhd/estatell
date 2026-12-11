<?php

namespace App\Console\Commands;

use App\Enums\ChannelProvider;
use App\Jobs\PullChannelRevisionsJob;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('channels:pull-revisions')]
#[Description('Queue a pull for every property with unacknowledged booking revisions, as a fallback for missed webhooks')]
class DispatchChannelRevisionPulls extends Command
{
    /**
     * The feed of the whole account is read once, and only a property with something in it is pulled: Channex limits
     * how often an account reads the feed.
     */
    public function handle(ChannelDriverManager $drivers): int
    {
        if (! ChannelProperty::query()->exists()) {
            return self::SUCCESS;
        }

        try {
            $revisions = $drivers->forProvider(ChannelProvider::Channex)->fetchRevisions(null);
        } catch (ChannexRetryLater $exception) {
            $this->warn($exception->getMessage());

            return self::SUCCESS;
        } catch (ChannexRequestFailed $exception) {
            report($exception);
            ChannelProperty::query()->update(['last_error' => $exception->getMessage()]);

            return self::FAILURE;
        }

        $ids = array_values(array_unique(array_filter(array_column($revisions, 'property_id'), is_string(...))));
        $count = 0;

        foreach (ChannelProperty::query()->whereIn('external_property_id', $ids)->orderBy('id')->pluck('id') as $id) {
            PullChannelRevisionsJob::dispatch($id);
            $count++;
        }

        $this->info("Queued {$count} revision pulls.");

        return self::SUCCESS;
    }
}
