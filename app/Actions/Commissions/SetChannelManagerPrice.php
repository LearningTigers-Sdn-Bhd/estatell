<?php

namespace App\Actions\Commissions;

use App\Models\ChannelManagerPrice;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Adds a Channel Manager only price from a start date: the platform default (no property) or one property's own. Past
 * rows are never edited, so a charged month keeps the price it used. Returns null when that scope already has a price on
 * that date. See docs/30-commission-fees/07-channel-manager-only-price.md.
 */
class SetChannelManagerPrice
{
    /**
     * @param  array{monthly_fee: string, included_rooms: int|null, extra_room_fee: string, booking_percent: string}  $price
     */
    public function __invoke(User $admin, ?Property $property, array $price, CarbonImmutable $effectiveFrom): ?ChannelManagerPrice
    {
        try {
            $row = DB::transaction(fn (): ChannelManagerPrice => ChannelManagerPrice::query()->create([
                ...$price,
                'property_id' => $property?->id,
                'effective_from' => $effectiveFrom->toDateString(),
                'created_by' => $admin->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        activity()
            ->performedOn($property ?? $row)
            ->causedBy($admin)
            ->event('created')
            ->withProperties([...$price, 'effective_from' => $effectiveFrom->toDateString(), 'scope' => $property === null ? 'platform' : 'property'])
            ->log('Channel Manager only price changed');

        return $row;
    }
}
