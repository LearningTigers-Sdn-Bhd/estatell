<?php

namespace App\Actions\Reservations;

use App\Models\Property;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class ShowReservationView
{
    public function __construct(
        private ReservationViews $views,
    ) {}

    /**
     * Put a hidden view back on the tab bar, in its place.
     *
     * Returns false when the view is gone or not hidden. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $key): bool
    {
        return DB::transaction(function () use ($property, $actor, $key): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null || ! $view->is_hidden) {
                return false;
            }

            $view->update(['is_hidden' => false]);

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.shown')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} shown");

            return true;
        });
    }
}
