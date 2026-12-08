<?php

namespace App\Actions\Reservations;

use App\Models\Property;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class HideReservationView
{
    public function __construct(
        private ReservationViews $views,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Take a view off the tab bar. It stays in the ⋮ menu of every tab under Hidden views. A built-in view gets its row now.
     *
     * Returns false when the view is gone, already hidden, or the last view shown. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $key): bool
    {
        return DB::transaction(function () use ($property, $actor, $key): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null || $view->is_hidden || count($this->views->visible($this->views->all($property))) <= 1) {
                return false;
            }

            $view->is_hidden = true;
            ($this->saveView)($view);

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.hidden')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} hidden");

            return true;
        });
    }
}
