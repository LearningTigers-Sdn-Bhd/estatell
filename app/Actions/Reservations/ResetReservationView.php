<?php

namespace App\Actions\Reservations;

use App\Models\Property;
use App\Models\ReservationView;
use App\Models\ReservationViewRemarkKind;
use App\Models\ReservationViewStatus;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class ResetReservationView
{
    public function __construct(
        private ReservationViews $views,
    ) {}

    /**
     * Put a built-in view back to its code default: name, icon, rule, filters, dates, sort and grouping. It keeps its place on the
     * tab bar, and a hidden view stays hidden.
     *
     * Returns null when the view is gone, custom or not changed, or when another view now uses its default name. Nothing
     * is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $key): ?ReservationView
    {
        return DB::transaction(function () use ($property, $actor, $key): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null || $view->builtin_key === null || ! $this->views->isChanged($view) || $this->views->nameTaken($property, $view->builtin_key->label(), $view)) {
                return null;
            }

            $default = $this->views->codeDefault($view->builtin_key, $view->position);
            $view->update($default->only(ReservationViews::VALUES));
            $view->statuses()->delete();
            $view->statuses()->createMany($default->statuses->map(fn (ReservationViewStatus $status): array => ['status' => $status->status])->all());
            $view->bookingSources()->detach();
            $view->companies()->detach();
            $view->salesPeople()->detach();
            $view->marketSegments()->detach();
            $view->remarkKinds()->delete();
            $view->remarkKinds()->createMany($default->remarkKinds->map(fn (ReservationViewRemarkKind $kind): array => ['kind' => $kind->kind])->all());

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.reset')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} reset to its default");

            return $view->load(['statuses', 'bookingSources', 'companies', 'salesPeople', 'marketSegments', 'remarkKinds']);
        });
    }
}
