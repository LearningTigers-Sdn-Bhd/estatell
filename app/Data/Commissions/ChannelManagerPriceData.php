<?php

namespace App\Data\Commissions;

use App\Data\Shared\BadgeData;
use App\Enums\CommissionRateStatus;
use App\Models\ChannelManagerPrice;
use Spatie\LaravelData\Data;

/**
 * One Channel Manager only price, the platform default or a property's own, with whether it is in force.
 */
class ChannelManagerPriceData extends Data
{
    /**
     * @param  int|null  $includedRooms  Rooms the monthly fee covers. Null: every room.
     */
    public function __construct(
        public int $id,
        public string $effectiveFrom,
        public string $monthlyFee,
        public ?int $includedRooms,
        public string $extraRoomFee,
        public string $bookingPercent,
        public BadgeData $status,
    ) {}

    public static function fromModel(ChannelManagerPrice $price, CommissionRateStatus $status): self
    {
        return new self(
            id: $price->id,
            effectiveFrom: $price->effective_from->toDateString(),
            monthlyFee: $price->monthly_fee,
            includedRooms: $price->included_rooms,
            extraRoomFee: $price->extra_room_fee,
            bookingPercent: $price->booking_percent,
            status: BadgeData::fromCommissionRateStatus($status),
        );
    }
}
