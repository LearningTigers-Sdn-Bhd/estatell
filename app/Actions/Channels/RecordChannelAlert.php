<?php

namespace App\Actions\Channels;

use App\Actions\Notifications\NotifyConnectionProblem;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\ChannelAlertEvent;
use App\Enums\NotificationType;
use App\Enums\WebhookEvent;
use App\Models\ChannelAlert;
use App\Models\ChannelProperty;

class RecordChannelAlert
{
    public function __construct(private NotifyConnectionProblem $notify) {}

    /**
     * Keep a problem the provider reported by webhook. The same event for the same revision is kept once while it is
     * open, because the provider repeats `non_acked_booking` until the booking is acknowledged. A booking that was not saved
     * because its room or rate is not linked also tells reservation staff (`ChannelBookingNotMatched`), once per alert.
     *
     * @param  array<string, mixed>  $payload  The webhook `payload`.
     */
    public function __invoke(ChannelProperty $channelProperty, ChannelAlertEvent $event, array $payload): ChannelAlert
    {
        $revisionId = $payload['booking_revision_id'] ?? $payload['revision_id'] ?? null;
        $revisionId = is_string($revisionId) ? $revisionId : null;

        if ($revisionId !== null) {
            $existing = ChannelAlert::query()
                ->where('channel_property_id', $channelProperty->id)
                ->where('event', $event)
                ->where('revision_id', $revisionId)
                ->open()
                ->first();

            if ($existing !== null) {
                return $existing;
            }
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

    private function notifyNotMatched(ChannelProperty $channelProperty, ChannelAlertEvent $event, ChannelAlert $alert): void
    {
        if (! in_array($event, [ChannelAlertEvent::BookingUnmappedRoom, ChannelAlertEvent::BookingUnmappedRate], true)) {
            return;
        }

        $property = $channelProperty->property;
        $booking = $alert->external_booking_id ?? __('from an OTA');

        ($this->notify)(
            $property,
            NotificationType::ChannelBookingNotMatched,
            __('OTA booking not saved'),
            $event === ChannelAlertEvent::BookingUnmappedRoom
                ? __('Booking :booking has a room that is not linked to your room types. The estatell team can see it too. Enter it by hand if the guest is coming.', ['booking' => $booking])
                : __('Booking :booking has a rate that is not linked to your rate plans. The estatell team can see it too. Enter it by hand if the guest is coming.', ['booking' => $booking]),
            route('reservations.index', ['property' => $property->code]),
        );
    }
}
