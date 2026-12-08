<?php

namespace App\Services\Reservations;

use App\Enums\BuiltinReservationView;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Models\BookingSource;
use App\Models\Company;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\ReservationView;
use App\Models\ReservationViewRemarkKind;
use App\Models\ReservationViewStatus;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The saved views of a property's reservations list, read from code and `reservation_views`. A built-in view with no
 * row is its code default; a stored row of a built-in replaces it. Custom views follow by position. Reads only. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class ReservationViews
{
    /**
     * The values Reset to default puts back on a built-in view, next to its statuses, remark kinds and the
     * sources, companies, sales people and segments, which no default has. Its position and hidden state are not among them.
     */
    public const array VALUES = ['name', 'icon', 'rule', 'date_offset_days', 'date_span_days', 'shows_everyone', 'sort', 'group_by'];

    /**
     * Every view of the property, hidden ones included, in tab order. Built-ins come from code unless stored.
     *
     * @return list<ReservationView>
     */
    public function all(Property $property): array
    {
        $stored = ReservationView::query()
            ->where('property_id', $property->id)
            ->with(['statuses', 'bookingSources', 'companies', 'salesPeople', 'marketSegments', 'remarkKinds'])
            ->get();
        $views = [];

        foreach (BuiltinReservationView::cases() as $position => $builtin) {
            $views[] = $stored->first(fn (ReservationView $view): bool => $view->builtin_key === $builtin)
                ?? $this->unsaved($property, $builtin, $position);
        }

        foreach ($stored as $view) {
            if ($view->builtin_key === null) {
                $views[] = $view;
            }
        }

        usort($views, fn (ReservationView $a, ReservationView $b): int => [$a->position, $a->builtin_key === null, $a->id] <=> [$b->position, $b->builtin_key === null, $b->id]);

        return $views;
    }

    /**
     * The views shown as tabs: every view that is not hidden.
     *
     * @param  list<ReservationView>  $views
     * @return list<ReservationView>
     */
    public function visible(array $views): array
    {
        return array_values(array_filter($views, fn (ReservationView $view): bool => ! $view->is_hidden));
    }

    /**
     * The open view of the request, from `filter[tab]`: a built-in key or a custom view id of the property. An old tab
     * link (`filter[status]=arrivals`, `departures`, `in_house` or `dietary`) opens its built-in view. Anything else opens
     * All, or the first tab while All is hidden.
     *
     * @param  list<ReservationView>  $views
     */
    public function open(array $views, Request $request): ReservationView
    {
        $value = $request->input('filter.tab');
        $key = is_string($value) && $value !== ''
            ? $value
            : BuiltinReservationView::fromLegacyTab($request->input('filter.status'))?->value;

        foreach ($views as $view) {
            if ($key !== null && $this->key($view) === $key) {
                return $view;
            }
        }

        foreach ($views as $view) {
            if ($view->builtin_key === BuiltinReservationView::All && ! $view->is_hidden) {
                return $view;
            }
        }

        return $this->visible($views)[0] ?? $views[0];
    }

    /**
     * The view of a `filter[tab]` key among the property's views, hidden ones included, or null for an unknown key or a
     * view of another property.
     */
    public function find(Property $property, string $key): ?ReservationView
    {
        foreach ($this->all($property) as $view) {
            if ($this->key($view) === $key) {
                return $view;
            }
        }

        return null;
    }

    /**
     * True when another view of the property has the name, ignoring case. Built-in names count while they have no row.
     */
    public function nameTaken(Property $property, string $name, ?ReservationView $except = null): bool
    {
        foreach ($this->all($property) as $view) {
            $same = $except !== null && $this->key($view) === $this->key($except);

            if (! $same && mb_strtolower($view->name) === mb_strtolower(trim($name))) {
                return true;
            }
        }

        return false;
    }

    /**
     * The `filter[tab]` value of a view: the built-in key, or the id of a custom view.
     */
    public function key(ReservationView $view): string
    {
        return $view->builtin_key->value ?? (string) $view->id;
    }

    /**
     * True when a built-in view no longer has the values of its code default, so Reset to default would change it. A
     * custom view has no default. Needs the filter relations. No default has a
     * source, company, sales person or segment.
     */
    public function isChanged(ReservationView $view): bool
    {
        if ($view->builtin_key === null || ! $view->exists) {
            return false;
        }

        $default = $this->codeDefault($view->builtin_key, $view->position);
        $statuses = fn (ReservationView $one): array => $one->statuses->map(fn (ReservationViewStatus $status): string => $status->status->value)->sort()->values()->all();
        $kinds = fn (ReservationView $one): array => $one->remarkKinds->map(fn (ReservationViewRemarkKind $kind): string => $kind->kind->value)->sort()->values()->all();

        $hasPicks = $view->bookingSources->isNotEmpty() || $view->companies->isNotEmpty() || $view->salesPeople->isNotEmpty() || $view->marketSegments->isNotEmpty();

        return $view->only(self::VALUES) !== $default->only(self::VALUES) || $statuses($view) !== $statuses($default) || $hasPicks || $kinds($view) !== $kinds($default);
    }

    private function unsaved(Property $property, BuiltinReservationView $builtin, int $position): ReservationView
    {
        $view = $this->codeDefault($builtin, $position);
        $view->property_id = $property->id;

        return $view;
    }

    /**
     * The code default of a built-in view, not saved and with no property.
     */
    public function codeDefault(BuiltinReservationView $builtin, int $position): ReservationView
    {
        $view = new ReservationView([
            'builtin_key' => $builtin,
            'name' => $builtin->label(),
            'icon' => $builtin->icon(),
            'position' => $position,
            'is_hidden' => false,
            'rule' => $builtin->rule(),
            'date_offset_days' => 0,
            'date_span_days' => null,
            'shows_everyone' => false,
            'sort' => 'arrival',
            'group_by' => ReservationGrouping::None,
        ]);

        $view->setRelation('bookingSources', (new BookingSource)->newCollection());
        $view->setRelation('companies', (new Company)->newCollection());
        $view->setRelation('salesPeople', (new User)->newCollection());
        $view->setRelation('marketSegments', (new MarketSegment)->newCollection());
        $view->setRelation('remarkKinds', (new ReservationViewRemarkKind)->newCollection(array_map(
            fn (RemarkKind $kind): ReservationViewRemarkKind => new ReservationViewRemarkKind(['kind' => $kind]),
            $builtin->remarkKinds(),
        )));

        return $view->setRelation('statuses', (new ReservationViewStatus)->newCollection(array_map(
            fn (ReservationStatus $status): ReservationViewStatus => new ReservationViewStatus(['status' => $status]),
            $builtin->statuses(),
        )));
    }
}
