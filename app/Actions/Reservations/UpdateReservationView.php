<?php

namespace App\Actions\Reservations;

use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\User;
use App\Services\Reservations\ReservationViews;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class UpdateReservationView
{
    public function __construct(
        private ReservationViews $views,
        private SaveReservationView $saveView,
    ) {}

    /**
     * Rename a view, or save the screen to it (`ReservationViewScreen`). A built-in view gets its row now. Statuses apply to the All rule only, and Everyone to
     * Arrivals and Departures only, so other rules drop them.
     *
     * Returns null when the view is gone or the name is taken ignoring case. Nothing is written or logged then.
     *
     * @param  array{name?: string, icon?: mixed, rule?: ReservationViewRule, statuses?: list<ReservationStatus>, sources?: list<int>, companies?: list<int>, sales_people?: list<int>, market_segments?: list<int>, remark_kinds?: list<RemarkKind>, shows_everyone?: bool, date_offset_days?: ?int, date_span_days?: ?int, sort?: string, group_by?: ReservationGrouping}  $attributes
     */
    public function __invoke(Property $property, User $actor, string $key, array $attributes): ?ReservationView
    {
        return DB::transaction(function () use ($property, $actor, $key, $attributes): ?ReservationView {
            Property::query()->lockForUpdate()->findOrFail($property->id);
            $view = $this->views->find($property, $key);

            if ($view === null || (isset($attributes['name']) && (trim($attributes['name']) === '' || $this->views->nameTaken($property, $attributes['name'], $view)))) {
                return null;
            }

            $view->fill(Arr::except($attributes, ['statuses', 'sources', 'companies', 'sales_people', 'market_segments', 'remark_kinds']));

            if (isset($attributes['name'])) {
                $view->name = trim($attributes['name']);
            }

            if ($view->date_offset_days === null) {
                $view->date_span_days = null;
            }

            if ($view->rule->movement() === null) {
                $view->shows_everyone = false;
            }

            ($this->saveView)($view);

            if ($view->rule !== ReservationViewRule::All) {
                $view->statuses()->delete();
            } elseif (array_key_exists('statuses', $attributes)) {
                $view->statuses()->delete();
                $view->statuses()->createMany(array_map(fn (ReservationStatus $status): array => ['status' => $status], $attributes['statuses']));
            }

            if (array_key_exists('sources', $attributes)) {
                $view->bookingSources()->sync($attributes['sources']);
            }

            if (array_key_exists('companies', $attributes)) {
                $view->companies()->sync($attributes['companies']);
            }

            if (array_key_exists('sales_people', $attributes)) {
                $view->salesPeople()->sync($attributes['sales_people']);
            }

            if (array_key_exists('market_segments', $attributes)) {
                $view->marketSegments()->sync($attributes['market_segments']);
            }

            if (array_key_exists('remark_kinds', $attributes)) {
                $view->remarkKinds()->delete();
                $view->remarkKinds()->createMany(array_map(fn (RemarkKind $kind): array => ['kind' => $kind], $attributes['remark_kinds']));
            }

            activity()
                ->performedOn($view)
                ->causedBy($actor)
                ->event('reservation_view.updated')
                ->withProperties(['property_id' => $property->id, 'reservation_view_id' => $view->id, 'name' => $view->name])
                ->log("Reservation view {$view->name} updated");

            return $view->load(['statuses', 'bookingSources', 'companies', 'salesPeople', 'marketSegments', 'remarkKinds']);
        });
    }
}
