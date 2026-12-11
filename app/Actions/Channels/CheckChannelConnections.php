<?php

namespace App\Actions\Channels;

use App\Enums\ChannelAlertEvent;
use App\Enums\ChannelConnectionStatus;
use App\Models\ChannelConnection;
use App\Models\ChannelProperty;
use App\Services\Channels\ChannelDriverManager;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;

class CheckChannelConnections
{
    public function __construct(private ChannelDriverManager $drivers, private RecordChannelAlert $recordChannelAlert) {}

    /**
     * Compare the OTA connections of a property with the ones Channex holds, and open an alert for each that is gone,
     * switched off there while it is active here, or has a deletion date (Channex deletes a connection 30 days after it
     * was paused). Nothing is changed. The same problem is kept once while its alert is open. Returns the problems
     * found, or null when Channex could not be read.
     */
    public function __invoke(ChannelProperty $channelProperty): ?int
    {
        $connections = ChannelConnection::query()
            ->with('otaChannel')
            ->where('channel_property_id', $channelProperty->id)
            ->whereNotNull('external_channel_id')
            ->orderBy('id')
            ->get();

        if ($connections->isEmpty()) {
            return 0;
        }

        try {
            $channels = collect($this->drivers->forProvider($channelProperty->provider)->channels($channelProperty->external_property_id))->keyBy('id');
        } catch (ChannexRetryLater) {
            return null;
        } catch (ChannexRequestFailed $exception) {
            report($exception);

            return null;
        }

        $problems = 0;

        foreach ($connections as $connection) {
            $problem = $this->problem($connection, $channels->get($connection->external_channel_id));

            if ($problem !== null) {
                [$event, $payload] = $problem;
                ($this->recordChannelAlert)($channelProperty, $event, ['channel_id' => $connection->external_channel_id, 'channel_name' => $connection->otaChannel->name, ...$payload]);
                $problems++;
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>|null  $channel
     * @return array{0: ChannelAlertEvent, 1: array<string, string>}|null
     */
    private function problem(ChannelConnection $connection, ?array $channel): ?array
    {
        $name = $connection->otaChannel->name;

        return match (true) {
            $channel === null => [ChannelAlertEvent::ConnectionChanged, ['error_type' => 'missing', 'message' => __(':channel is no longer connected at the Channel Manager. Disconnect it here, then connect and map it again.', ['channel' => $name])]],
            filled($channel['expected_removal_date'] ?? null) => [ChannelAlertEvent::ChannelRemovalWarning, ['removal_date' => substr((string) $channel['expected_removal_date'], 0, 10)]],
            $connection->status === ChannelConnectionStatus::Active && ($channel['is_active'] ?? true) === false => [ChannelAlertEvent::ConnectionChanged, ['error_type' => 'switched_off', 'message' => __(':channel is active here and switched off at the Channel Manager, so nothing is sent to it.', ['channel' => $name])]],
            default => null,
        };
    }
}
