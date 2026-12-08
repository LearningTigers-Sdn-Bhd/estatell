<?php

namespace App\Actions\Reservations;

use App\Models\Property;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class DeleteReservationView
{
    public function __construct(
        private ReservationViews $views,
    ) {}

    /**
     * Delete a custom view and its statuses.
     *
     * Returns false when the view is gone or built in (built-in views are hidden, never deleted), or when it is the last
     * view shown. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $key): bool
    {
        return DB::transaction(function () use ($property, $actor, $key): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);
            $visible = $this->views->visible($this->views->all($property));

            if ($view === null || $view->builtin_key !== null || (! $view->is_hidden && count($visible) <= 1)) {
                return false;
            }

            $view->delete();

            activity()
                ->causedBy($actor)
                ->event('reservation_view.deleted')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} deleted");

            return true;
        });
    }
}
