<?php

namespace App\Http\Controllers\Group;

use App\Data\Group\GroupReservationRowData;
use App\Data\Property\CurrencyData;
use App\Data\Reports\ReportLayoutColumnData;
use App\Data\Reports\ReportLayoutData;
use App\Data\Reservations\ReservationListItemData;
use App\Data\Reservations\ReservationStatusCountData;
use App\Data\Reservations\ReservationViewData;
use App\Enums\ColumnAlign;
use App\Enums\RemarkKind;
use App\Enums\ReportKey;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationStatus;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Requests\Group\GroupReservationsRequest;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Models\Reservation;
use App\Models\ReservationView;
use App\Services\Boats\ReservationBoatSummary;
use App\Services\Group\GroupReservationList;
use App\Services\Group\GroupReservations;
use App\Services\Group\GroupTableExport;
use App\Services\Packages\ReservationPackageTags;
use App\Services\Property\PropertyToday;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationFilterOptions;
use App\Services\Reservations\ReservationRoomBox;
use App\Services\Reservations\ReservationViews;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Group › Reservations: every property's bookings in one list, with the property list's tabs and filters, and its CSV
 * and PDF. See docs/03-staff/05-group-mode.md#reservations.
 */
class GroupReservationsController extends Controller
{
    public function __construct(private GroupReservations $reservations, private PropertyToday $propertyToday) {}

    /**
     * The property list's built-in tabs, filters and sort over every property whose role shows reservations. A row
     * carries its property and currency; guest names show only where the role shows guests.
     */
    public function index(Request $request, PropertyGroup $propertyGroup, GroupReservationList $list, ReservationDirectory $directory, ReservationViews $viewList, ReservationRoomBox $roomBox, ReservationBoatSummary $boatSummary, ReservationPackageTags $packageTags, BookingSourceOptions $sourceOptions, ReservationFilterOptions $filterOptions, ReportLayoutResolver $layouts): Response
    {
        /** @var Collection<int, Property> $properties */
        $properties = $request->attributes->get(EnsureGroupAccess::PROPERTIES);
        [$visible, $guests, $leftOut] = $this->reservations->scope($request->user(), $properties);
        $visible = $visible->load('settings')->sortBy('name')->values();
        $picked = $list->picked($visible, $request);
        $listed = $picked === null ? $visible : $visible->where('id', $picked->id)->values();
        // With no property listed (no role shows reservations) the dates still need one: the list is empty.
        $first = $listed->first() ?? $properties->firstOrFail();
        $businessDates = $list->businessDates($listed);
        $businessDate = $businessDates[$first->id] ?? $directory->defaultStayFrom($first);
        $views = $list->views();
        $open = $viewList->open($views, $request);
        $filters = $list->filters($first, $request, $open, $businessDate, $picked !== null);
        $scope = $list->scope($listed, $businessDates, $businessDate, $filters, $request, $guests);
        $reservations = $directory->paginate($scope, $request, $filters);
        $page = $reservations->getCollection();
        $groups = $directory->groupHeadings($scope, $filters, $reservations);
        $listsRooms = $filters->groupBy->listsRooms();
        $openCount = $listsRooms ? $directory->count($scope, $filters) : $reservations->total();
        $listedRows = $page->unique();
        $byId = $visible->keyBy('id');
        $autoAssign = fn (int $propertyId): bool => (bool) $byId[$propertyId]->settings?->auto_assign_rooms;
        $boxes = [];

        foreach ($listsRooms ? [] : $page->groupBy('property_id') as $propertyId => $rows) {
            $boxes += $roomBox->forReservations($rows, $autoAssign($propertyId));
        }

        $repeats = array_flip($directory->repeatReservationIds($scope, $listedRows));
        $boats = $boatSummary->forReservations($listedRows->filter(fn (Reservation $reservation): bool => Transportation::allows($byId[$reservation->property_id], TransportMode::Boat)));
        $packages = $packageTags->forReservations($listedRows);
        $count = function (ReservationView $view) use ($open, $openCount, $list, $first, $request, $businessDate, $picked, $listed, $businessDates, $guests, $directory): int {
            if ($view === $open) {
                return $openCount;
            }

            $viewFilters = $list->filters($first, $request, $view, $businessDate, $picked !== null, withStatuses: false);

            return $directory->count($list->scope($listed, $businessDates, $businessDate, $viewFilters, $request, $guests), $viewFilters);
        };
        $viewData = fn (ReservationView $view, ?int $count): ReservationViewData => ReservationViewData::fromModel($view, $viewList->key($view), $count, false);
        $currencies = $listed->map(fn (Property $property): ?string => $property->settings?->currency->getCurrencyCode())->unique();
        $layout = $layouts->defaults($first, ReportKey::Reservations);

        $reservations->setCollection($page->map(function (Reservation $reservation) use ($listsRooms, $roomBox, $autoAssign, $boxes, $repeats, $guests, $boats, $packages, $byId): ReservationListItemData {
            $unit = $listsRooms ? $reservation->units->firstOrFail('id', $reservation->getAttribute('row_unit_id')) : null;

            return ReservationListItemData::fromModel(
                $reservation,
                $unit === null ? $boxes[$reservation->id] : $roomBox->forUnit($unit, $reservation->getAttribute('row_assigned'), $autoAssign($reservation->property_id)),
                isset($repeats[$reservation->id]),
                $guests[$reservation->property_id] ?? false,
                $boats[$reservation->id] ?? null,
                $packages[$reservation->id] ?? null,
                $unit,
            )->inGroup($byId[$reservation->property_id], $guests[$reservation->property_id] ?? false);
        }));

        return Inertia::render('group/reservations', [
            'group' => ['id' => $propertyGroup->id, 'name' => $propertyGroup->name],
            'reservations' => ReservationListItemData::collect($reservations, PaginatedDataCollection::class),
            'views' => array_map(fn (ReservationView $view): ReservationViewData => $viewData($view, $count($view)), $views),
            'openView' => $viewData($open, $openCount),
            'statusOptions' => ReservationStatusCountData::options($directory->statusCounts($scope, $filters)),
            'quickDatesFrom' => $businessDate->toDateString(),
            'movementDate' => $open->rule->movement() === null ? null : $filters->stayFrom,
            'businessDates' => count(array_unique(array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $businessDates))) > 1
                ? array_values($listed->map(fn (Property $property): array => ['name' => $property->name, 'date' => $businessDates[$property->id]->toDateString()])->all())
                : [],
            'filters' => [
                'search' => $filters->search ?? '',
                'tab' => $viewList->key($open),
                'statuses' => array_map(fn (ReservationStatus $status): string => $status->value, $filters->statuses),
                'sources' => array_map(strval(...), $filters->sources),
                'companies' => array_map(strval(...), $filters->companies),
                'salesPeople' => array_map(strval(...), $filters->salesPeople),
                'marketSegments' => array_map(strval(...), $filters->marketSegments),
                'remarks' => array_column($filters->remarks, 'value'),
                'movement' => $filters->everyone ? ReservationDirectory::MOVEMENT_EVERYONE : '',
                'day' => $directory->day($request) ?? '',
                'stay' => $open->rule->movement() === null ? ['mode' => $filters->stayMode, 'from' => $filters->stayFrom, 'to' => $filters->stayTo] : $directory->stay($first, $request, $open, $businessDate),
            ],
            'property' => $picked === null ? '' : $picked->code,
            'properties' => array_values($visible->map(fn (Property $property): array => ['value' => $property->code, 'label' => $property->name])->all()),
            'leftOut' => $leftOut,
            'remarkKinds' => array_map(fn (RemarkKind $kind): array => ['value' => $kind->value, 'label' => $kind->shortLabel()], RemarkKind::cases()),
            'sort' => $filters->sort,
            'sorts' => $directory->sortOptions(),
            'groupBy' => $filters->groupBy,
            'groupings' => ReservationGrouping::options(inGroup: true),
            'groups' => $groups,
            'sources' => $picked === null ? [] : $sourceOptions->forFilter($picked, $filters->sources),
            'filterOptions' => $picked === null ? ['companies' => [], 'salesPeople' => [], 'marketSegments' => []] : $filterOptions->all($picked),
            'currency' => $currencies->count() === 1 && $first->settings !== null ? CurrencyData::fromCurrency($first->settings->currency) : null,
            'hasReservations' => Reservation::query()->whereIn('property_id', $listed->modelKeys())->exists(),
            'layout' => new ReportLayoutData($layout->orientation, [
                new ReportLayoutColumnData('property', __('Property'), ColumnAlign::Left, true, ColumnAlign::Left),
                ...$layout->columns,
            ]),
        ]);
    }

    public function export(GroupReservationsRequest $request, PropertyGroup $propertyGroup, GroupTableExport $export): StreamedResponse
    {
        $table = $this->table($request, $propertyGroup);

        return $export->csv($table['filename'], GroupReservationRowData::csvHeadings(), $table['rows']);
    }

    public function pdf(GroupReservationsRequest $request, PropertyGroup $propertyGroup, GroupTableExport $export): HttpResponse
    {
        $table = $this->table($request, $propertyGroup);

        return $export->pdf($table['filename'], $propertyGroup->name, __('Reservations'), $table['subtitle'], GroupReservationRowData::csvHeadings(), $table['rows']);
    }

    /**
     * Every matching booking, up to `GroupReservations::EXPORT_LIMIT`, and the filters in words for the PDF.
     *
     * @return array{filename: string, subtitle: string, rows: list<list<string|int|null>>}
     */
    private function table(GroupReservationsRequest $request, PropertyGroup $propertyGroup): array
    {
        [$properties, $guests, , $filters] = $this->open($request);
        $rows = array_map(fn (GroupReservationRowData $row): array => $row->csv(), $this->reservations->all($properties, $guests, $filters));
        $parts = array_filter([
            $filters['search'] === null ? null : __('Search ":search"', ['search' => $filters['search']]),
            $filters['status']?->label(),
            match (true) {
                $filters['from'] !== null && $filters['to'] !== null => __('Stays :from – :to', ['from' => $filters['from'], 'to' => $filters['to']]),
                $filters['from'] !== null => __('Stays from :from', ['from' => $filters['from']]),
                $filters['to'] !== null => __('Stays to :to', ['to' => $filters['to']]),
                default => __('Every date'),
            },
            $filters['property'] === null ? null : $properties->firstWhere('code', $filters['property'])?->name,
        ]);

        return [
            'filename' => Str::slug("{$propertyGroup->name} reservations"),
            'subtitle' => implode(' · ', $parts),
            'rows' => $rows,
        ];
    }

    /**
     * @return array{0: Collection<int, Property>, 1: array<int, bool>, 2: list<string>, 3: array{search: ?string, status: ?ReservationStatus, from: ?string, to: ?string, property: ?string}}
     */
    private function open(GroupReservationsRequest $request): array
    {
        /** @var Collection<int, Property> $properties */
        $properties = $request->attributes->get(EnsureGroupAccess::PROPERTIES);
        [$visible, $guests, $leftOut] = $this->reservations->scope($request->user(), $properties);
        $filters = $request->filters($this->propertyToday->date($properties->firstOrFail())->toDateString());

        return [$visible, $guests, $leftOut, $filters];
    }
}
