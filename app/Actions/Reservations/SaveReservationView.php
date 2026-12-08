<?php

namespace App\Actions\Reservations;

use App\Models\ReservationView;
use App\Models\ReservationViewRemarkKind;
use App\Models\ReservationViewStatus;

class SaveReservationView
{
    /**
     * Save a view. A built-in view with no row yet gets one, with the statuses and remark kinds of its code default. Call it inside the
     * caller's transaction, with the property locked.
     */
    public function __invoke(ReservationView $view): ReservationView
    {
        $isNew = ! $view->exists;
        $statuses = $isNew && $view->relationLoaded('statuses') ? $view->statuses : null;
        $kinds = $isNew && $view->relationLoaded('remarkKinds') ? $view->remarkKinds : null;

        $view->save();

        if ($statuses !== null) {
            $view->statuses()->createMany($statuses->map(fn (ReservationViewStatus $status): array => ['status' => $status->status])->all());
            $view->load('statuses');
        }

        if ($kinds !== null) {
            $view->remarkKinds()->createMany($kinds->map(fn (ReservationViewRemarkKind $kind): array => ['kind' => $kind->kind])->all());
            $view->load('remarkKinds');
        }

        return $view;
    }
}
