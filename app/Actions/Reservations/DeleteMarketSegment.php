<?php

namespace App\Actions\Reservations;

use App\Models\MarketSegment;
use App\Models\User;
use App\Services\Reservations\MarketSegments;
use Illuminate\Support\Facades\DB;

class DeleteMarketSegment
{
    public function __construct(private MarketSegments $segments) {}

    /**
     * Soft delete a segment. It leaves Settings and the picker; the bookings that have it keep it. Logs
     * `market_segment.deleted`. See docs/soft-delete.md.
     *
     * Returns false, without writing or logging, while a Confirmed or In house booking has it.
     */
    public function __invoke(User $actor, MarketSegment $segment): bool
    {
        return DB::transaction(function () use ($actor, $segment): bool {
            $segment = MarketSegment::query()->lockForUpdate()->findOrFail($segment->id);

            if ($this->segments->isUsedByOpenBooking($segment)) {
                return false;
            }

            $segment->delete();

            activity()
                ->performedOn($segment)
                ->causedBy($actor)
                ->event('market_segment.deleted')
                ->withProperties(['property_id' => $segment->property_id, 'name' => $segment->name])
                ->log('Market segment deleted');

            return true;
        });
    }
}
