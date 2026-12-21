<?php

namespace App\Actions\Channels;

use App\Enums\ChannelAlertEvent;
use App\Features\ChannelManager;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Laravel\Pennant\Feature;
use Throwable;

class PullChannelRevisions
{
    /** Seconds to wait after Channex refused the feed request, so a bad key is not retried in a loop. */
    private const FAILURE_RETRY_SECONDS = 300;

    public function __construct(
        private ChannelDriverManager $drivers,
        private StoreChannelRevision $storeChannelRevision,
        private IngestChannelBooking $ingestChannelBooking,
        private RecordChannelAlert $recordChannelAlert,
    ) {}

    /**
     * Read the revisions the provider has not seen acknowledged and save each one, oldest first. A property that is
     * not on the channel manager is skipped. A rate limit or provider error stops the pull and returns the seconds to
     * wait before the next try; the revisions stay unacknowledged at the provider, so none is lost. A revision
     * that is refused, cannot be read or fails unexpectedly does not stop the others. Returns null when the pull ran through.
     */
    public function __invoke(ChannelProperty $channelProperty): ?int
    {
        $channelProperty->loadMissing('property');

        if (! Feature::for($channelProperty->property)->active(ChannelManager::class)) {
            return null;
        }

        try {
            $revisions = $this->drivers->forProvider($channelProperty->provider)->fetchRevisions($channelProperty->external_property_id);
        } catch (ChannexRetryLater $exception) {
            return $exception->retryAfter;
        } catch (ChannexRequestFailed $exception) {
            report($exception);
            $channelProperty->update(['last_error' => $exception->getMessage()]);

            return self::FAILURE_RETRY_SECONDS;
        }

        foreach ($revisions as $revision) {
            $stored = ($this->storeChannelRevision)($channelProperty, $revision);

            if ($stored === null) {
                $this->alertUnreadable($channelProperty, $revision);

                continue;
            }

            try {
                ($this->ingestChannelBooking)($stored);
            } catch (Throwable $exception) {
                report($exception);
                $this->keepError($stored);
            }
        }

        return null;
    }

    /**
     * A revision without an id, a booking or a kind we know is not stored, so the alert is the only sign of it here.
     *
     * @param  array<string, mixed>  $revision
     */
    private function alertUnreadable(ChannelProperty $channelProperty, array $revision): void
    {
        ($this->recordChannelAlert)($channelProperty, ChannelAlertEvent::NonAckedBooking, [
            'booking_revision_id' => $revision['id'] ?? 'unknown',
            'booking_id' => $revision['booking_id'] ?? null,
            'message' => __('estatell cannot read this booking (status: :status).', ['status' => filled($revision['status'] ?? null) ? (string) $revision['status'] : '-']),
        ]);
    }

    /**
     * The error on a revision that was not saved. One that was saved and failed after it (a notification, the
     * acknowledgement) is only acknowledged by the next pull.
     */
    private function keepError(ChannelBookingRevision $revision): void
    {
        ChannelBookingRevision::query()->whereKey($revision->id)->whereNull('processed_at')->update(['error' => __('estatell could not save this booking. The error is in the server log.')]);
    }
}
