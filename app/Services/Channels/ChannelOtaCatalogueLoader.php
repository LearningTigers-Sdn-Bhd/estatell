<?php

namespace App\Services\Channels;

use App\Enums\ChannelProvider;
use App\Models\ChannelConnection;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;

/**
 * Reads the OTA's rooms and rates for a connection, through the channel manager. It writes nothing.
 */
class ChannelOtaCatalogueLoader
{
    public function __construct(private ChannelDriverManager $drivers) {}

    public function __invoke(ChannelConnection $connection): ChannelOtaCatalogue
    {
        $connection->loadMissing('otaChannel');
        $ota = $connection->otaChannel;

        try {
            $details = $this->drivers->forProvider(ChannelProvider::Channex)->mappingDetails((string) $ota->channex_code, [...$connection->settings, ...$connection->secrets ?? []]);
        } catch (ChannexRetryLater) {
            return new ChannelOtaCatalogue(ChannelActionResult::failedForNow(__('The Channel Manager is busy or not reachable. Try again in a minute.')));
        } catch (ChannexRequestFailed) {
            return new ChannelOtaCatalogue(ChannelActionResult::failed(ChannelContractSettings::isUsedBy($ota->channex_code)
                ? __(':channel did not give its rooms. Check the login and the contract, and that the Channel Manager is the provider in the extranet.', ['channel' => $ota->name])
                : __(':channel did not give its rooms and rates. Check the hotel ID and that the Channel Manager is the provider in the extranet.', ['channel' => $ota->name])));
        }

        return new ChannelOtaCatalogue(
            ChannelActionResult::ok(__('Rooms and rates fetched from :channel.', ['channel' => $ota->name])),
            (string) ($details['pricing_type'] ?? ''),
            isset($details['room_id_dictionary']) ? $this->roomsOnly($details['room_id_dictionary']['values'] ?? []) : array_values($details['rooms'] ?? []),
        );
    }

    /**
     * The rooms of an OTA that maps a room as a whole (Hotelbeds). Its rates cannot be mapped, so each room gets one line:
     * a rate with no code and no guest counts.
     *
     * @param  array<int|string, array<string, mixed>>  $rooms
     * @return list<array<string, mixed>>
     */
    private function roomsOnly(array $rooms): array
    {
        return array_values(array_map(fn (array $room): array => [...$room, 'rates' => [['id' => '', 'title' => '']]], $rooms));
    }
}
