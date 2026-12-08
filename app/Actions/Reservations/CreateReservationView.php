<?php

namespace App\Actions\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewIcon;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\ReservationViewColumn;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use App\Services\Reservations\ReservationViewScreen;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateReservationView
{
    public function __construct(
        private ReservationViews $views,
        private ReservationViewScreen $screen,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Save the screen as a custom view after the others: the rule of the open view, with the filters, dates, sort
     * and grouping on screen (`ReservationViewScreen`). The caller checks that the screen can be saved. `$from` is the view it starts
     * from: its own fields are copied, and without any the new view follows the property's too.
     *
     * Returns null when the name is taken ignoring case. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $name, ReservationViewIcon $icon, ReservationListFiltersData $filters, ReservationView $from): ?ReservationView
    {
        return DB::transaction(function () use ($property, $actor, $name, $icon, $filters, $from): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $name = trim($name);

            if ($name === '' || $this->views->nameTaken($property, $name)) {
                return null;
            }

            $values = $this->screen->values($property, $filters);
            $view = new ReservationView([
                ...Arr::except($values, ['statuses', 'sources', 'companies', 'sales_people', 'market_segments', 'remark_kinds']),
                'name' => $name,
                'icon' => $icon,
                'position' => max([-1, ...array_map(fn (ReservationView $view): int => $view->position, $this->views->all($property))]) + 1,
                'is_hidden' => false,
                'orientation' => $from->orientation,
            ]);
            $view->property_id = $property->id;
            ($this->saveView)($view);

            $view->statuses()->createMany(array_map(fn (ReservationStatus $status): array => ['status' => $status], $values['statuses']));
            $view->bookingSources()->sync($values['sources']);
            $view->companies()->sync($values['companies']);
            $view->salesPeople()->sync($values['sales_people']);
            $view->marketSegments()->sync($values['market_segments']);
            $view->remarkKinds()->createMany(array_map(fn (RemarkKind $kind): array => ['kind' => $kind], $values['remark_kinds']));
            $view->columns()->createMany($from->columns->map(fn (ReservationViewColumn $column): array => $column->only(['column_key', 'position', 'is_visible', 'align']))->all());

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.created')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} created");

            return $view;
        });
    }
}
