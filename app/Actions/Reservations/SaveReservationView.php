<?php

namespace App\Actions\Reservations;

use App\Models\ReservationView;
use App\Models\ReservationViewStatus;

class SaveReservationView
{
    /**
     * Save a view. A built-in view with no row yet gets one, with the statuses of its code default. Call it inside the
     * caller's transaction, with the property locked.
     */
    public function __invoke(ReservationView $view): ReservationView
    {
        $isNew = ! $view->exists;
        $statuses = $isNew && $view->relationLoaded('statuses') ? $view->statuses : null;

        $view->save();

        if ($statuses !== null) {
            $view->statuses()->createMany($statuses->map(fn (ReservationViewStatus $status): array => ['status' => $status->status])->all());
            $view->load('statuses');
        }

        return $view;
    }
}
