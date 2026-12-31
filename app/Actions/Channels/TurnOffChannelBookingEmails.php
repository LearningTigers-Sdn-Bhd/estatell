<?php

namespace App\Actions\Channels;

use App\Enums\ChannelProvider;
use App\Models\ChannelConnection;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexChannelMapper;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;

class TurnOffChannelBookingEmails
{
    public function __construct(private ChannelDriverManager $drivers, private ChannexChannelMapper $mapper) {}

    /**
     * Turn off the booking emails Channex sends for a connection that still has them on. Only `settings` is sent, so
     * Channex keeps the mapping. It replaces the settings as a whole, so the ones it holds are read first and sent back.
     * A password it hides is taken from ours; without one the connection is refused, so its OTA login is never
     * overwritten. Returns null when the emails are already off. A dry run changes nothing.
     */
    public function __invoke(ChannelConnection $connection, bool $dryRun = false): ?ChannelActionResult
    {
        $driver = $this->drivers->forProvider(ChannelProvider::Channex);

        try {
            $current = $driver->channel((string) $connection->external_channel_id)['settings'] ?? [];

            if (! filter_var($current['send_email_notifications'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                return null;
            }

            $readable = array_filter($current, fn (mixed $value): bool => ! $this->isMasked($value));
            $settings = [...$connection->secrets ?? [], ...$readable];

            if (array_diff_key($current, $settings) !== []) {
                return ChannelActionResult::failed(__('The Channel Manager hides a password we do not hold. Turn the emails off there by hand.'));
            }

            if ($dryRun) {
                return ChannelActionResult::ok(__('Booking emails are on.'));
            }

            $driver->updateChannel((string) $connection->external_channel_id, ['settings' => $this->mapper->withoutBookingEmails($settings)]);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('The Channel Manager refused the request.'));
        }

        $connection->update(['settings' => $this->mapper->withoutBookingEmails($connection->settings)]);

        activity()
            ->performedOn($connection->channelProperty->property)
            ->event('channel.booking_emails_off')
            ->withProperties(['connection_id' => $connection->id])
            ->log('Channel Manager booking emails turned off');

        return ChannelActionResult::ok(__('Booking emails turned off.'));
    }

    private function isMasked(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[*•]+$/u', $value) === 1;
    }
}
