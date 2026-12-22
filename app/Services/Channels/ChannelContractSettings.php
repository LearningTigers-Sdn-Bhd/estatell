<?php

namespace App\Services\Channels;

/**
 * The connection settings of an OTA that connects by contract. Its adapter asks for a login only: the contract codes are
 * not among its params, so the adapter descriptor cannot tell us, and these OTAs are named here.
 */
class ChannelContractSettings
{
    /** @var list<string> */
    public const KEYS = ['hotel_code', 'contract_sequence', 'incoming_office_code'];

    /** @var list<string> The params that hold the login the contracts are read with. */
    public const LOGIN = ['user', 'password'];

    /** @var list<string> */
    private const ADAPTERS = ['Hotelbeds'];

    public static function isUsedBy(?string $adapterCode): bool
    {
        return in_array($adapterCode, self::ADAPTERS, true);
    }

    /**
     * The contract codes in the input, with their type unchanged. Null when one is missing or is not a code.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string|int>|null
     */
    public static function from(array $input): ?array
    {
        $codes = [];

        foreach (self::KEYS as $key) {
            $value = $input[$key] ?? null;

            if (! (is_int($value) || (is_string($value) && trim($value) !== ''))) {
                return null;
            }

            $codes[$key] = $value;
        }

        return $codes;
    }
}
