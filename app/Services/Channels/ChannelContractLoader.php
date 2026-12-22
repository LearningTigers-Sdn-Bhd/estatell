<?php

namespace App\Services\Channels;

use App\Enums\ChannelProvider;
use App\Models\OtaChannel;
use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use SensitiveParameter;

/**
 * Reads the hotels and contracts an OTA login can use, through the channel manager, for an OTA that connects by contract
 * (Hotelbeds). It writes nothing, and the password goes only to the channel manager.
 */
class ChannelContractLoader
{
    public function __construct(private ChannelDriverManager $drivers) {}

    public function __invoke(OtaChannel $ota, string $username, #[SensitiveParameter] string $password): ChannelContractList
    {
        if ($ota->channex_code === null || ! $ota->is_active) {
            return $this->failed(__(':channel is not offered by the Channel Manager yet. Connect it in the Channel Manager by hand.', ['channel' => $ota->name]));
        }

        if (blank($username) || blank($password)) {
            return $this->failed(__('Enter the :channel username and password first.', ['channel' => $ota->name]));
        }

        try {
            $details = $this->drivers->forProvider(ChannelProvider::Channex)->connectionDetails($ota->channex_code, ['user' => trim($username), 'password' => $password]);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return new ChannelContractList(ChannelActionResult::fromProviderFailure(
                $exception,
                __(':channel refused the login. Check the username and password, choose our channel manager as the provider in the extranet, then try again.', ['channel' => $ota->name]),
            ));
        }

        $contracts = $this->contracts($details['hotels']);

        if ($contracts === []) {
            return $this->failed(__('This login has no :channel contracts yet. Ask :channel to add one.', ['channel' => $ota->name]));
        }

        return new ChannelContractList(ChannelActionResult::ok(__('Contracts fetched from :channel.', ['channel' => $ota->name])), $contracts);
    }

    /**
     * One entry per contract, in the provider's order. A contract without all three codes cannot be connected, so it is
     * left out.
     *
     * @param  list<array<string, mixed>>  $hotels
     * @return list<ChannelContract>
     */
    private function contracts(array $hotels): array
    {
        $contracts = [];

        foreach ($hotels as $hotel) {
            foreach ($hotel['contracts'] ?? [] as $contract) {
                $hotelCode = $contract['hotel_code'] ?? $hotel['id'] ?? null;
                $sequence = $contract['contract_sequence'] ?? null;
                $office = $contract['incoming_office_code'] ?? null;

                if (blank($hotelCode) || blank($sequence) || blank($office)) {
                    continue;
                }

                $contracts[] = new ChannelContract(
                    hotelName: (string) ($hotel['title'] ?? $hotelCode),
                    contractName: (string) ($contract['contract_name'] ?? $sequence),
                    hotelCode: $hotelCode,
                    contractSequence: $sequence,
                    incomingOfficeCode: $office,
                );
            }
        }

        return $contracts;
    }

    private function failed(string $message): ChannelContractList
    {
        return new ChannelContractList(ChannelActionResult::failed($message));
    }
}
