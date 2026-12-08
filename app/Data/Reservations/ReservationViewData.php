<?php

namespace App\Data\Reservations;

use App\Enums\ReservationGrouping;
use App\Enums\ReservationViewIcon;
use App\Enums\ReservationViewRule;
use App\Models\ReservationView;
use App\Models\ReservationViewRemarkKind;
use App\Models\ReservationViewStatus;
use Spatie\LaravelData\Data;

/**
 * One saved view of the reservations list: a tab with its count, and the values the page compares the filters with,
 * so the URL keeps only what differs from the open view. `key` is the `filter[tab]` value. `count` is null for a
 * hidden view. `isChanged` is true for a built-in view that differs from its code default, for Reset to default. `statuses`, `sources`, `companies`, `salesPeople`, `marketSegments` (ids) and `remarks` are empty for any, and `movement` is `all` for Everyone, as in the page filters.
 * `dateOffsetDays` null is all dates and `dateSpanDays` null open-ended, for the quick dates. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class ReservationViewData extends Data
{
    /**
     * @param  list<string>  $statuses
     * @param  list<string>  $sources
     * @param  list<string>  $companies
     * @param  list<string>  $salesPeople
     * @param  list<string>  $marketSegments
     * @param  list<string>  $remarks
     */
    public function __construct(
        public string $key,
        public string $name,
        public ReservationViewIcon $icon,
        public ReservationViewRule $rule,
        public bool $isBuiltin,
        public bool $isHidden,
        public bool $isChanged,
        public ?int $count,
        public array $statuses,
        public array $sources,
        public array $companies,
        public array $salesPeople,
        public array $marketSegments,
        public array $remarks,
        public string $movement,
        public string $sort,
        public ReservationGrouping $groupBy,
        public ?int $dateOffsetDays,
        public ?int $dateSpanDays,
    ) {}

    public static function fromModel(ReservationView $view, string $key, ?int $count, bool $isChanged): self
    {
        return new self(
            key: $key,
            name: $view->name,
            icon: $view->icon,
            rule: $view->rule,
            isBuiltin: $view->builtin_key !== null,
            isHidden: $view->is_hidden,
            isChanged: $isChanged,
            count: $count,
            statuses: array_values(array_map(fn (ReservationViewStatus $status): string => $status->status->value, $view->statuses->all())),
            sources: array_map(strval(...), array_values($view->bookingSources->modelKeys())),
            companies: array_map(strval(...), array_values($view->companies->modelKeys())),
            salesPeople: array_map(strval(...), array_values($view->salesPeople->modelKeys())),
            marketSegments: array_map(strval(...), array_values($view->marketSegments->modelKeys())),
            remarks: array_values(array_map(fn (ReservationViewRemarkKind $kind): string => $kind->kind->value, $view->remarkKinds->all())),
            movement: $view->shows_everyone ? 'all' : '',
            sort: $view->sort,
            groupBy: $view->group_by,
            dateOffsetDays: $view->date_offset_days,
            dateSpanDays: $view->date_span_days,
        );
    }
}
