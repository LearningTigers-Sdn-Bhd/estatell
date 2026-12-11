<?php

namespace App\Jobs;

use App\Actions\Notifications\FetchEmailInsights;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Fetches the content score of a guest email a minute after it leaves. A failed call tries 3 times in all; after that
 * the score and the promotion flag stay empty, and Sending health leaves the email out of the average.
 * See docs/38-guest-emails/08-deliverability.md#the-score.
 */
class FetchEmailInsightsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $guestEmailSendId)
    {
        $this->afterCommit();
    }

    public function handle(FetchEmailInsights $fetch): void
    {
        $fetch($this->guestEmailSendId);
    }
}
