<?php

namespace App\Services\Channels;

use App\Enums\ChannelProvider;
use App\Models\OtaChannel;
use App\Services\Channels\Channex\ChannexChannelMapper;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;

/**
 * Asks the OTA, through the channel manager, whether it knows the hotel ID and accepts the provider. It writes nothing.
 */
class ChannelConnectionChecker
{
    public function __construct(private ChannelDriverManager $drivers, private ChannexChannelMapper $mapper) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function __invoke(OtaChannel $ota, array $input): ChannelConnectionCheck
    {
        if ($ota->channex_code === null || ! $ota->is_active) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(__(':channel is not offered by the Channel Manager yet. Connect it in the Channel Manager by hand.', ['channel' => $ota->name])));
        }

        $driver = $this->drivers->forProvider(ChannelProvider::Channex);

        try {
            $adapter = $driver->adapter($ota->channex_code);
            $settings = $this->mapper->settings($adapter, $input);
            $secrets = $this->mapper->secretNames($adapter);

            if (ChannelHotelId::from($settings) === null) {
                return new ChannelConnectionCheck(ChannelActionResult::failed(__('Enter the :channel hotel ID first.', ['channel' => $ota->name])));
            }

            foreach ($secrets as $name) {
                if (blank($settings[$name] ?? null)) {
                    return new ChannelConnectionCheck(ChannelActionResult::failed(__('Enter the :field for :channel first.', ['field' => $adapter['params'][$name]['title'] ?? $name, 'channel' => $ota->name])));
                }
            }

            $test = $driver->testConnection($ota->channex_code, $settings);
        } catch (ChannexRetryLater) {
            return new ChannelConnectionCheck(ChannelActionResult::failedForNow(__('The Channel Manager is busy or not reachable. Try again in a minute.')));
        } catch (ChannexRequestFailed) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(__('The Channel Manager refused the :channel settings. Check the hotel ID, then test again.', ['channel' => $ota->name])));
        }

        if (! $test['success']) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(__(':channel refused the connection. Choose our channel manager as the provider in the extranet, check the hotel ID, then test again.', ['channel' => $ota->name])));
        }

        return new ChannelConnectionCheck(ChannelActionResult::ok(__(':channel sees the Channel Manager as the provider for hotel :hotel.', ['channel' => $ota->name, 'hotel' => ChannelHotelId::from($settings)])), $settings, $secrets);
    }
}
