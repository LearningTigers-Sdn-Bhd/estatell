<?php

namespace App\Http\Controllers\Group;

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
use App\Http\Requests\Group\ExportGroupReservationsRequest;
use App\Models\Property;
use App\Models\PropertyGroup;
use App\Models\Reservation;
use App\Models\ReservationView;
use App\Services\Boats\ReservationBoatSummary;
use App\Services\Group\GroupReservationExport;
use App\Services\Group\GroupReservationList;
use App\Services\Group\GroupTableExport;
use App\Services\Packages\ReservationPackageTags;
use App\Services\Reports\ReportLayoutResolver;
use App\Services\Reports\ReportSpreadsheet;
use App\Services\Reservations\BookingSourceOptions;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationFilterOptions;
use App\Services\Reservations\ReservationRoomBox;
use App\Services\Reservations\ReservationViews;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Group › Reservations: every property's bookings in one list, with the property list's tabs and filters, and its PDF,
 * CSV and Excel files. See docs/03-staff/05-group-mode.md#reservations.
 */
class GroupReservationsController extends Controller
{
    /**
     * The property list's built-in tabs, filters and sort over every property whose role shows reservations. A row
     * carries its property and currency; guest names show only where the role shows guests.
     */
    public function index(Request $request, PropertyGroup $propertyGroup, GroupReservationList $list, ReservationDirectory $directory, ReservationViews $viewList, ReservationRoomBox $roomBox, ReservationBoatSummary $boatSummary, ReservationPackageTags $packageTags, BookingSourceOptions $sourceOptions, ReservationFilterOptions $filterOptions, ReportLayoutResolver $layouts): Response
    {
        /** @var Collection<int, Property> $properties */
        $properties = $request->attributes->get(EnsureGroupAccess::PROPERTIES);
        $screen = $list->screen($request, $properties);
        $visible = $screen->visible;
        $guests = $screen->guests;
        $leftOut = $screen->leftOut;
        $picked = $screen->picked;
        $listed = $screen->listed;
        $first = $screen->first;
        $businessDates = $screen->businessDates;
        $businessDate = $screen->businessDate;
        $open = $screen->open;
        $filters = $screen->filters;
        $scope = $screen->scope;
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
            'views' => array_map(fn (ReservationView $view): ReservationViewData => $viewData($view, $count($view)), $screen->views),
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

    /**
     * The PDF of the list on screen for the dates sent: no letterhead, like the other group exports.
     */
    public function pdf(ExportGroupReservationsRequest $request, PropertyGroup $propertyGroup, GroupReservationList $list, GroupReservationExport $export, GroupTableExport $tableExport): HttpResponse
    {
        $screen = $list->screen($request, $request->attributes->get(EnsureGroupAccess::PROPERTIES));
        $table = $export->table($screen, $export->rows($screen, $request->from(), $request->to()));

        return $tableExport->pdf(
            $export->filename($propertyGroup, $request->from(), $request->to()),
            $propertyGroup->name,
            __('Reservations'),
            $export->subtitle($screen, $request->from(), $request->to()),
            $table['headings'],
            $table['rows'],
            headingRows: $table['headingRows'],
        );
    }

    /**
     * The CSV or Excel file of the list on screen for the dates sent. Grouped, a Group column comes first.
     */
    public function spreadsheet(ExportGroupReservationsRequest $request, PropertyGroup $propertyGroup, GroupReservationList $list, GroupReservationExport $export, ReportSpreadsheet $spreadsheet): BinaryFileResponse
    {
        $screen = $list->screen($request, $request->attributes->get(EnsureGroupAccess::PROPERTIES));
        $format = $request->spreadsheetFormat();

        return response()
            ->download($spreadsheet->write(
                $export->layout($screen),
                $export->rows($screen, $request->from(), $request->to()),
                $format,
                null,
                $export->currency($screen),
                withGroup: $export->grouped($screen),
            ), $export->filename($propertyGroup, $request->from(), $request->to(), $format))
            ->deleteFileAfterSend();
    }
}
