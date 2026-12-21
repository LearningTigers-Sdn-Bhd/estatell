<?php

namespace App\Actions\Channels;

use App\Enums\ChannelMessageSender;
use App\Models\ChannelBookingRevision;
use App\Models\ChannelMessage;
use App\Models\ChannelMessageThread;
use App\Models\ChannelProperty;
use App\Notifications\ChannelGuestMessageReceived;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Dashboard\ChannelNames;
use App\Services\Staff\PropertyStaff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SyncChannelMessageThread
{
    /** Guest messages older than this send no notification, so the first read of old chats is quiet. */
    public const int NOTIFY_WITHIN_HOURS = 24;

    public function __construct(
        private ChannelDriverManager $drivers,
        private ChannelNames $names,
        private PropertyStaff $propertyStaff,
    ) {}

    /**
     * Read one OTA guest chat and its messages from the channel manager and save what is new. An Airbnb chat is
     * skipped: Airbnb runs on its own platform (decided 2026-12-18). The chat is linked to the reservation of its
     * booking. Staff with `channel.reply` get one notification for new guest messages from the last 24 hours. Returns
     * how many messages were new. See docs/21-channels/10-guest-messages.md.
     *
     * @param  array<string, mixed>|null  $thread  The chat as the provider lists it; read again when null
     */
    public function __invoke(ChannelProperty $channelProperty, string $externalThreadId, ?array $thread = null): int
    {
        $driver = $this->drivers->forProvider($channelProperty->provider);
        $thread ??= $driver->messageThread($externalThreadId);
        $provider = (string) ($thread['provider'] ?? '');

        if (self::isAirbnb($provider)) {
            return 0;
        }

        $messages = $driver->threadMessages($externalThreadId);

        [$saved, $newGuestMessages, $newCount] = DB::transaction(function () use ($channelProperty, $externalThreadId, $thread, $provider, $messages): array {
            $saved = ChannelMessageThread::query()->lockForUpdate()->firstOrNew(['external_thread_id' => $externalThreadId]);
            $bookingId = is_string($thread['booking_id'] ?? null) ? $thread['booking_id'] : $saved->external_booking_id;

            $saved->fill([
                'property_id' => $channelProperty->property_id,
                'channel_property_id' => $channelProperty->id,
                'external_booking_id' => $bookingId,
                'reservation_id' => $this->reservationId($channelProperty, $bookingId) ?? $saved->reservation_id,
                'provider' => $provider,
                'is_closed' => ($thread['is_closed'] ?? false) === true,
            ]);

            if ($saved->text_purged_at === null && filled($thread['title'] ?? null)) {
                $saved->guest_name = trim((string) $thread['title']);
            }

            $saved->save();
            $new = [];

            foreach ($messages as $message) {
                $id = $message['id'] ?? null;

                if (! is_string($id) || ChannelMessage::query()->where('external_message_id', $id)->exists()) {
                    continue;
                }

                $new[] = $saved->messages()->create([
                    'external_message_id' => $id,
                    'sender' => ChannelMessageSender::tryFrom((string) ($message['sender'] ?? '')) ?? ChannelMessageSender::System,
                    'body' => filled($message['message'] ?? null) ? (string) $message['message'] : null,
                    'attachment_count' => is_array($message['attachments'] ?? null) ? count($message['attachments']) : 0,
                    'sent_at' => self::time($message['inserted_at'] ?? null) ?? now(),
                ]);
            }

            $last = $saved->messages()->orderByDesc('sent_at')->orderByDesc('id')->first();
            $saved->forceFill([
                'last_sender' => $last?->sender,
                'last_message_at' => $last?->sent_at,
                'message_count' => $saved->messages()->count(),
            ])->save();

            $recent = now()->subHours(self::NOTIFY_WITHIN_HOURS);

            return [$saved, array_values(array_filter($new, fn (ChannelMessage $message): bool => $message->sender === ChannelMessageSender::Guest && $message->sent_at->greaterThanOrEqualTo($recent))), count($new)];
        });

        if ($newGuestMessages !== []) {
            $this->notify($saved, end($newGuestMessages));
        }

        return $newCount;
    }

    public static function isAirbnb(string $provider): bool
    {
        return str_contains(strtolower($provider), 'airbnb');
    }

    /**
     * A provider timestamp, which is UTC without a zone.
     */
    public static function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    private function reservationId(ChannelProperty $channelProperty, ?string $bookingId): ?int
    {
        if ($bookingId === null) {
            return null;
        }

        return ChannelBookingRevision::query()
            ->where('channel_property_id', $channelProperty->id)
            ->where('external_booking_id', $bookingId)
            ->whereNotNull('reservation_id')
            ->latest('id')
            ->value('reservation_id');
    }

    private function notify(ChannelMessageThread $thread, ChannelMessage $message): void
    {
        $thread->loadMissing('property');
        $notification = new ChannelGuestMessageReceived(
            $thread->id,
            $thread->property->code,
            $thread->property->name,
            $this->names->byCode()[$thread->provider] ?? $thread->provider,
            $thread->guest_name,
            (string) $message->body,
        );

        Notification::send($this->propertyStaff->withPermission($thread->property_id, (string) $notification->type->recipientPermission()), $notification);
    }
}
