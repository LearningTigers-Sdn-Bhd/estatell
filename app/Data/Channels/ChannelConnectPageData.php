<?php

namespace App\Data\Channels;

use App\Data\Platform\AdminOtaListRowData;
use App\Models\OtaChannel;
use App\Models\Property;
use App\Models\PropertyOtaCredential;
use App\Models\User;
use App\Services\Channels\ChannelContractSettings;
use App\Services\Channels\ChannelHotelId;
use Spatie\LaravelData\Data;

/**
 * The Connect page: the adapter fields and the OTA lists row and owner contact shown in the reference rail.
 * `usesContract` marks an OTA that needs its contract chosen after the login (Hotelbeds).
 */
class ChannelConnectPageData extends Data
{
    /**
     * @param  list<ChannelConnectFieldData>  $fields
     * @param  array<string, string|bool|int|null>  $values
     */
    public function __construct(
        public int $otaChannelId,
        public string $otaName,
        public array $fields,
        public array $values,
        public bool $usesContract,
        public ?AdminOtaListRowData $otaList,
        public ?string $ownerName,
        public ?string $ownerEmail,
        public ?string $ownerPhone,
    ) {}

    /**
     * Expects the OTA lists row with `channel` loaded. The hotel ID starts from the row's property ID, as typed text only:
     * nothing written here goes back to OTA lists.
     *
     * @param  list<ChannelConnectFieldData>  $fields
     */
    public static function forProperty(Property $property, OtaChannel $ota, array $fields, ?PropertyOtaCredential $credential, ?User $owner): self
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->name] = $field->default;
        }

        $hotelKey = array_find(ChannelHotelId::KEYS, fn (string $key): bool => array_key_exists($key, $values));

        if ($credential !== null && $hotelKey !== null) {
            $values[$hotelKey] = $credential->property_code;
        }

        return new self(
            otaChannelId: $ota->id,
            otaName: $ota->name,
            fields: $fields,
            values: $values,
            usesContract: ChannelContractSettings::isUsedBy($ota->channex_code),
            otaList: $credential === null ? null : AdminOtaListRowData::fromModel($credential),
            ownerName: $owner?->name,
            ownerEmail: $owner?->email,
            ownerPhone: $property->contact_phone,
        );
    }
}
