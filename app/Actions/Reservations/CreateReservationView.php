<?php

namespace App\Actions\Reservations;

use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\ReservationViewIcon;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\User;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViews;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CreateReservationView
{
    public function __construct(
        private ReservationViews $views,
        private ReservationDirectory $directory,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Save the screen as a custom view after the others: the rule of the open view, with the filters, dates and sort
     * on screen. Stay dates become relative to the business date: All dates is no offset and an open end no span.
     *
     * Returns null when the name is taken ignoring case. Nothing is written or logged then.
     */
    public function __invoke(Property $property, User $actor, string $name, ReservationViewIcon $icon, ReservationListFiltersData $filters): ?ReservationView
    {
        return DB::transaction(function () use ($property, $actor, $name, $icon, $filters): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $name = trim($name);

            if ($name === '' || $this->views->nameTaken($property, $name)) {
                return null;
            }

            [$offset, $span] = $this->relativeDates($property, $filters);
            $view = new ReservationView([
                'name' => $name,
                'icon' => $icon,
                'position' => max([-1, ...array_map(fn (ReservationView $view): int => $view->position, $this->views->all($property))]) + 1,
                'is_hidden' => false,
                'rule' => $filters->rule,
                'date_offset_days' => $offset,
                'date_span_days' => $span,
                'booking_source_id' => $filters->source,
                'remark_kind' => $filters->remark,
                'shows_everyone' => $filters->rule->movement() !== null && $filters->everyone,
                'sort' => $filters->sort,
            ]);
            $view->property_id = $property->id;
            ($this->saveView)($view);

            if ($filters->rule->movement() === null) {
                $view->statuses()->createMany(array_map(fn ($status): array => ['status' => $status], $filters->statuses));
            }

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.created')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} created");

            return $view;
        });
    }

    /**
     * The offset and span of the filters' dates from the business date. The Arrivals and Departures rules carry their
     * one date in both ends.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function relativeDates(Property $property, ReservationListFiltersData $filters): array
    {
        if ($filters->stayMode === 'all' || $filters->stayFrom === null) {
            return [null, null];
        }

        $businessDate = $this->directory->defaultStayFrom($property);
        $from = CarbonImmutable::parse($filters->stayFrom);
        $offset = (int) $businessDate->diffInDays($from, false);

        if ($filters->rule->movement() !== null || $filters->stayTo === null) {
            return [$offset, null];
        }

        return [$offset, max(1, min(366, (int) $from->diffInDays(CarbonImmutable::parse($filters->stayTo), false) + 1))];
    }
}
