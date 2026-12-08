<?php

namespace App\Actions\Reservations;

use App\Actions\Reports\ResetReportLayout;
use App\Enums\ReportKey;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\User;
use App\Services\Reservations\ReservationViewFields;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Facades\DB;

class ResetReservationViewFields
{
    public function __construct(
        private ReservationViews $views,
        private ReservationViewFields $fields,
        private ResetReportLayout $resetReportLayout,
    ) {}

    /**
     * Drop the own fields of a view, so it follows the property's again. On the All view it puts the property's fields
     * back to the code default. Does nothing to a view with no own fields.
     *
     * Returns null when the view is gone. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $key): ?ReservationView
    {
        return DB::transaction(function () use ($property, $actor, $key): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null) {
                return null;
            }

            if ($this->fields->usesPropertyFields($view)) {
                ($this->resetReportLayout)($actor, $property, ReportKey::Reservations);

                return $view;
            }

            if ($view->orientation === null) {
                return $view;
            }

            $view->columns()->delete();
            $view->update(['orientation' => null]);

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.fields_updated')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name, 'reset' => true])
                ->log("Fields of reservation view {$view->name} reset");

            return $view;
        });
    }
}
