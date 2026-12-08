<?php

namespace App\Actions\Reservations;

use App\Models\Property;
use App\Models\ReservationView;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class MoveReservationView
{
    public function __construct(
        private ReservationViews $views,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Move a view one tab left or right, past the next view that is not hidden. Every view of the property then gets
     * its position saved, so every built-in view gets a row.
     *
     * Returns false when the view is gone or already first (left) or last (right). Nothing is written or logged then.
     *
     * @param  'left'|'right'  $direction
     */
    public function __invoke(Property $property, User $actor, string $key, string $direction): bool
    {
        return DB::transaction(function () use ($property, $actor, $key, $direction): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $all = $this->views->all($property);
            $visible = $this->views->visible($all);
            $keys = array_map($this->views->key(...), $visible);
            $at = array_search($key, $keys, true);
            $neighbour = $at === false ? null : ($visible[$direction === 'left' ? $at - 1 : $at + 1] ?? null);

            if ($at === false || $neighbour === null) {
                return false;
            }

            $view = $visible[$at];
            $order = array_values(array_filter($all, fn (ReservationView $one): bool => $one !== $view));
            $place = array_search($neighbour, $order, true) + ($direction === 'left' ? 0 : 1);
            array_splice($order, $place, 0, [$view]);

            foreach ($order as $position => $one) {
                if ($one->position !== $position || ! $one->exists) {
                    $one->position = $position;
                    ($this->saveView)($one);
                }
            }

            activity()
                ->causedBy($actor)
                ->event('reservation_view.moved')
                ->withProperties(['property_id' => $property->id, 'reservation_view' => $key, 'order' => array_map($this->views->key(...), $order)])
                ->log("Reservation view {$view->name} moved {$direction}");

            return true;
        });
    }
}
