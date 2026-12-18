<?php

namespace App\Services\Commissions;

use App\Data\Commissions\ChannelManagerOnlySummaryData;
use App\Data\Commissions\ChannelManagerPriceData;
use App\Enums\CommissionRateStatus;
use App\Models\ChannelManagerPrice;
use App\Models\Property;
use App\Models\Room;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Reads the price of Channel Manager only: a property's own price in force on a date, else the platform default. And
 * works out a month's fee from it. See docs/30-commission-fees/07-channel-manager-only-price.md.
 */
class ChannelManagerPrices
{
    /**
     * The price in force on the date: the property's own when it has one by then, else the platform default. Null when
     * neither is set.
     */
    public function on(Property $property, CarbonImmutable $date): ?ChannelManagerPrice
    {
        return $this->latest(ChannelManagerPrice::query()->where('property_id', $property->id), $date)
            ?? $this->latest(ChannelManagerPrice::query()->platform(), $date);
    }

    /**
     * The platform default prices (no property), or one property's own, newest first, each Scheduled, Current or Past.
     *
     * @return list<ChannelManagerPriceData>
     */
    public function history(?Property $property): array
    {
        $today = today('Asia/Kuala_Lumpur')->toDateString();
        $currentSeen = false;

        return array_values(ChannelManagerPrice::query()
            ->when($property === null, fn (Builder $query) => $query->platform(), fn (Builder $query) => $query->where('property_id', $property->id))
            ->latest('effective_from')
            ->get()
            ->map(function (ChannelManagerPrice $price) use ($today, &$currentSeen): ChannelManagerPriceData {
                $status = match (true) {
                    $price->effective_from->toDateString() > $today => CommissionRateStatus::Scheduled,
                    $currentSeen => CommissionRateStatus::Past,
                    default => CommissionRateStatus::Current,
                };
                $currentSeen = $currentSeen || $status === CommissionRateStatus::Current;

                return ChannelManagerPriceData::fromModel($price, $status);
            })
            ->all());
    }

    /**
     * One property's price for its admin Commissions tab, with this month's fee at today's room count.
     */
    public function summary(Property $property): ChannelManagerOnlySummaryData
    {
        $today = today('Asia/Kuala_Lumpur')->toImmutable();
        $price = $this->on($property, $today);
        $rooms = Room::query()->where('property_id', $property->id)->active()->count();

        return new ChannelManagerOnlySummaryData(
            product: $property->product,
            current: $price === null ? null : ChannelManagerPriceData::fromModel($price, CommissionRateStatus::Current),
            isOwn: $this->hasOwn($property, $today),
            rooms: $rooms,
            extraRooms: $price === null ? 0 : $this->extraRooms($price, $rooms),
            monthlyFee: $price === null ? null : $this->monthlyFee($price, $rooms),
            currency: $property->loadMissing('settings')->settings->currency->getCurrencyCode(),
            ownPrices: $this->history($property),
        );
    }

    /**
     * Whether the property has its own price on the date, rather than the platform default.
     */
    public function hasOwn(Property $property, CarbonImmutable $date): bool
    {
        return $this->latest(ChannelManagerPrice::query()->where('property_id', $property->id), $date) !== null;
    }

    /**
     * The rooms above the ones the monthly fee covers.
     */
    public function extraRooms(ChannelManagerPrice $price, int $rooms): int
    {
        return $price->included_rooms === null ? 0 : max(0, $rooms - $price->included_rooms);
    }

    /**
     * The fee for a month: the monthly fee and each room above the ones it covers, cut to the days charged out of the
     * days in the month.
     */
    public function monthlyFee(ChannelManagerPrice $price, int $rooms, int $daysCharged = 1, int $daysInMonth = 1): string
    {
        return (string) BigDecimal::of($price->monthly_fee)
            ->plus(BigDecimal::of($price->extra_room_fee)->multipliedBy($this->extraRooms($price, $rooms)))
            ->multipliedBy($daysCharged)
            ->dividedBy($daysInMonth, 2, RoundingMode::HalfUp);
    }

    /**
     * @param  Builder<ChannelManagerPrice>  $query
     */
    private function latest(Builder $query, CarbonImmutable $date): ?ChannelManagerPrice
    {
        return $query->whereDate('effective_from', '<=', $date->toDateString())->latest('effective_from')->first();
    }
}
