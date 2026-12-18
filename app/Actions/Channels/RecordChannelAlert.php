<?php

namespace App\Actions\Channels;

use App\Actions\Notifications\NotifyConnectionProblem;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\ChannelAlertEvent;
use App\Enums\NotificationType;
use App\Enums\WebhookEvent;
use App\Models\ChannelAlert;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelProperty;

class RecordChannelAlert
{
    public function __construct(private NotifyConnectionProblem $notify) {}

    /**
     * Keep a problem the provider reported by webhook. The same event for the same revision is kept once while it is
     * open, because the provider repeats `non_acked_booking` until the booking is acknowledged. A problem of one OTA
     * connection is also kept once (see `existing`). A booking that was not saved because its room or rate is not
     * linked, or that is still not saved after 30 minutes (`non_acked_booking`), also tells reservation staff
     * (`ChannelBookingNotMatched`), once per alert.
     *
     * @param  array<string, mixed>  $payload  The webhook `payload`.
     */
    public function __invoke(ChannelProperty $channelProperty, ChannelAlertEvent $event, array $payload): ChannelAlert
    {
        $revisionId = $payload['booking_revision_id'] ?? $payload['revision_id'] ?? null;
        $revisionId = is_string($revisionId) ? $revisionId : null;

        $existing = $this->existing($channelProperty, $event, $revisionId, $payload);

        if ($existing !== null) {
            if ($event->isRemovalWarning()) {
                $existing->update(['payload' => $payload]);
            }

            return $existing;
        }

        $bookingId = $payload['booking_id'] ?? null;

        $alert = ChannelAlert::query()->create([
            'channel_property_id' => $channelProperty->id,
            'event' => $event,
            'external_booking_id' => is_string($bookingId) ? $bookingId : null,
            'revision_id' => $revisionId,
            'payload' => $payload,
        ]);

        app(TriggerWebhook::class)(WebhookEvent::ChannelAlert, $channelProperty->property_id, ChannelAlert::class, $alert->id);
        $this->notifyNotMatched($channelProperty, $event, $alert);

        return $alert;
    }

    /**
     * The open alert that already says this. Besides a revision, a problem of one OTA connection or of one error
     * type is kept once, because Channex repeats a sync error on every update it sends.
     *
     * @param  array<string, mixed>  $payload
     */
    private function existing(ChannelProperty $channelProperty, ChannelAlertEvent $event, ?string $revisionId, array $payload): ?ChannelAlert
    {
        $channelId = $payload['channel_id'] ?? null;
        $errorType = $payload['error_type'] ?? null;
        $query = ChannelAlert::query()->where('channel_property_id', $channelProperty->id)->where('event', $event)->open();

        return match (true) {
            $revisionId !== null => $query->where('revision_id', $revisionId)->first(),
            is_string($channelId) || is_string($errorType) => $query
                ->whereNull('revision_id')
                ->where(fn ($query) => is_string($channelId) ? $query->where('payload->channel_id', $channelId) : $query->whereNull('payload->channel_id'))
                ->where(fn ($query) => is_string($errorType) ? $query->where('payload->error_type', $errorType) : $query->whereNull('payload->error_type'))
                ->first(),
            $event->isRemovalWarning() => $query->first(),
            default => null,
        };
    }

    private function notifyNotMatched(ChannelProperty $channelProperty, ChannelAlertEvent $event, ChannelAlert $alert): void
    {
        $body = match ($event) {
            ChannelAlertEvent::BookingUnmappedRoom => __('Booking :booking has a room that is not linked to your room types. The estatell team can see it too. Enter it by hand if the guest is coming.'),
            ChannelAlertEvent::BookingUnmappedRate => __('Booking :booking has a rate that is not linked to your rate plans. The estatell team can see it too. Enter it by hand if the guest is coming.'),
            ChannelAlertEvent::NonAckedBooking => $this->isSaved($channelProperty, $alert) ? null : __('Booking :booking is still not saved after 30 minutes. The estatell team can see it too. Enter it by hand if the guest is coming.'),
            default => null,
        };

        if ($body === null) {
            return;
        }

        $property = $channelProperty->property;

        ($this->notify)(
            $property,
            NotificationType::ChannelBookingNotMatched,
            __('OTA booking not saved'),
            strtr($body, [':booking' => $alert->external_booking_id ?? __('from an OTA')]),
            route('reservations.index', ['property' => $property->code]),
        );
    }

    /**
     * Whether estatell saved the revision and only its acknowledgement is late, so the hotel misses nothing.
     */
    private function isSaved(ChannelProperty $channelProperty, ChannelAlert $alert): bool
    {
        return $alert->revision_id !== null && ChannelBookingRevision::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('revision_id', $alert->revision_id)
            ->whereNotNull('processed_at')
            ->exists();
    }
}
