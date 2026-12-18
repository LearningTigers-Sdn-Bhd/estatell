<?php

namespace App\Actions\Channels;

use App\Enums\ChannelMessageSender;
use App\Models\ChannelMessageThread;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Illuminate\Support\Facades\DB;

class SendChannelMessage
{
    public function __construct(private ChannelDriverManager $drivers) {}

    /**
     * Send a staff reply to the guest of an OTA chat through the channel manager, then save it as the hotel's message
     * with the staff member. Nothing is saved when the provider refuses it. The AI assistant never replies here
     * (decided 2026-12-18). See docs/21-channels/10-guest-messages.md.
     */
    public function __invoke(User $actor, ChannelMessageThread $thread, string $text): ChannelActionResult
    {
        $text = trim($text);
        $thread->loadMissing('channelProperty');

        try {
            $sent = $this->drivers->forProvider($thread->channelProperty->provider)->sendMessage($thread->external_thread_id, $text);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('The OTA did not take the message. Reply on the OTA extranet instead.'));
        }

        DB::transaction(function () use ($actor, $thread, $text, $sent): void {
            $message = $thread->messages()->firstOrCreate(
                ['external_message_id' => is_string($sent['id'] ?? null) ? $sent['id'] : 'sent-'.str()->uuid()],
                [
                    'sender' => ChannelMessageSender::Property,
                    'body' => $text,
                    'sent_by_user_id' => $actor->id,
                    'sent_at' => SyncChannelMessageThread::time($sent['inserted_at'] ?? null) ?? now(),
                ],
            );

            $thread->forceFill([
                'last_sender' => ChannelMessageSender::Property,
                'last_message_at' => $message->sent_at,
                'message_count' => $thread->messages()->count(),
            ])->save();

            activity()
                ->performedOn($thread->property)
                ->causedBy($actor)
                ->event('channel.message_sent')
                ->withProperties(['property_id' => $thread->property_id, 'thread_id' => $thread->id])
                ->log('OTA guest message sent');
        });

        return ChannelActionResult::ok(__('Message sent to the guest.'));
    }
}
