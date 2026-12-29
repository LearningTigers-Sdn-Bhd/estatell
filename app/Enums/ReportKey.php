<?php

namespace App\Enums;

use App\Data\Reports\ReportBreakdown;
use App\Data\Reports\ReportColumn;
use App\Data\Reports\ReportFilters;
use App\Data\Reports\ReportRow;
use App\Data\Reports\ReportSection;
use App\Data\Reports\ReportTotals;
use App\Features\AiAssistant;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Models\Facility;
use App\Models\Property;
use App\Models\RoomType;
use App\Models\Tax;
use App\Services\Reports\AgentPaymentsReport;
use App\Services\Reports\ArrivalsReport;
use App\Services\Reports\BoatManifestReport;
use App\Services\Reports\BookingChangesReport;
use App\Services\Reports\BookingPerformanceReport;
use App\Services\Reports\CheckedOutReport;
use App\Services\Reports\DailyChargesReport;
use App\Services\Reports\DailyRevenueReport;
use App\Services\Reports\DeparturesReport;
use App\Services\Reports\DepositLiabilityReport;
use App\Services\Reports\FacilityBookingsReport;
use App\Services\Reports\FolioLedgerReport;
use App\Services\Reports\HasBreakdown;
use App\Services\Reports\HasNote;
use App\Services\Reports\HasSections;
use App\Services\Reports\HasTotals;
use App\Services\Reports\HistoryForecastReport;
use App\Services\Reports\HousekeepingItemsReport;
use App\Services\Reports\HousekeepingLogReport;
use App\Services\Reports\HousekeepingTasksReport;
use App\Services\Reports\HouseStatusReport;
use App\Services\Reports\InHouseReport;
use App\Services\Reports\InvoiceSummaryReport;
use App\Services\Reports\MealCountsReport;
use App\Services\Reports\NightAuditHistoryReport;
use App\Services\Reports\NonNationalGuestsReport;
use App\Services\Reports\OccupancyByRoomTypeReport;
use App\Services\Reports\OccupancyReport;
use App\Services\Reports\OutstandingBalanceReport;
use App\Services\Reports\PaymentsReport;
use App\Services\Reports\PoliceReport;
use App\Services\Reports\Report;
use App\Services\Reports\ReservationsReport;
use App\Services\Reports\RevenueReport;
use App\Services\Reports\RoomsOnBooksReport;
use App\Services\Reports\TaxReport;
use App\Services\Reports\TransferManifestReport;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Pennant\Feature;
use LogicException;

/**
 * The reports in the registry. The value is the URL slug (`/p/{code}/reports/arrivals`) and the route name suffix.
 * See docs/22-reports/01-core-reports.md.
 */
enum ReportKey: string
{
    case Arrivals = 'arrivals';
    case Departures = 'departures';
    case InHouse = 'in-house';
    case Occupancy = 'occupancy';
    case HistoryForecast = 'history-forecast';
    case OccupancyByRoomType = 'occupancy-by-room-type';
    case OnTheBooks = 'on-the-books';
    case BookingChanges = 'booking-changes';
    case Revenue = 'revenue';
    case Payments = 'payments';
    case FolioLedger = 'folio-ledger';
    case Tax = 'tax';
    case MealCounts = 'meal-counts';
    case NightAuditHistory = 'night-audit-history';
    case OutstandingBalance = 'outstanding-balance';
    case DepositLiability = 'deposit-liability';
    case InvoiceSummary = 'invoice-summary';
    case NonNationalGuests = 'non-national-guests';
    case PoliceReport = 'police-report';
    case HousekeepingTasks = 'housekeeping-tasks';

    case HousekeepingItems = 'housekeeping-items';
    case HousekeepingLog = 'housekeeping-log';

    case HouseStatus = 'house-status';

    case AgentPayments = 'agent-payments';
    case BoatManifest = 'boat-manifest';
    case CheckedOut = 'checked-out';
    case DailyRevenue = 'daily-revenue';
    case DailyCharges = 'daily-charges';
    case Guests = 'guests';
    case AiChats = 'ai-chats';
    case BookingPerformance = 'booking-performance';
    case FacilityBookings = 'facility-bookings';
    case TransferManifest = 'transfer-manifest';
    case Reservations = 'reservations';

    public function label(): string
    {
        return match ($this) {
            self::Arrivals => __('Arrivals'),
            self::Departures => __('Departures'),
            self::InHouse => __('In-house'),
            self::Occupancy => __('Occupancy'),
            self::OccupancyByRoomType => __('Occupancy by room type'),
            self::Revenue => __('Revenue'),
            self::Payments => __('Payments'),
            self::FolioLedger => __('Folio ledger'),
            self::Tax => __('Tax'),
            self::MealCounts => __('Meal counts'),
            self::NightAuditHistory => __('Night audit history'),
            self::OutstandingBalance => __('Outstanding balance'),
            self::DepositLiability => __('Deposit liability'),
            self::InvoiceSummary => __('Invoice summary'),
            self::NonNationalGuests => __('Non-national guests'),
            self::PoliceReport => __('Police report'),
            self::HousekeepingTasks => __('Housekeeping tasks'),
            self::HousekeepingItems => __('Housekeeping items'),
            self::HousekeepingLog => __('Housekeeping log'),
            self::HouseStatus => __('House status'),
            self::AgentPayments => __('Agent payments due'),
            self::BoatManifest => __('Boat manifest'),
            self::CheckedOut => __('Checked out'),
            self::DailyRevenue => __('Daily revenue'),
            self::DailyCharges => __('Daily charges'),
            self::Guests => __('Guests'),
            self::AiChats => __('Chat handovers'),
            self::BookingPerformance => __('Booking performance'),
            self::FacilityBookings => __('Activities & facilities'),
            self::TransferManifest => __('Transfer manifest'),
            self::HistoryForecast => __('History & forecast'),
            self::OnTheBooks => __('On the books'),
            self::BookingChanges => __('Booking changes'),
            self::Reservations => __('Reservations'),
        };
    }

    public function category(): ReportCategory
    {
        return match ($this) {
            self::Arrivals, self::Departures, self::InHouse, self::PoliceReport, self::HousekeepingTasks, self::HousekeepingItems, self::HousekeepingLog, self::HouseStatus, self::BoatManifest, self::CheckedOut, self::Guests, self::AiChats, self::FacilityBookings, self::TransferManifest, self::Reservations => ReportCategory::FrontDesk,
            self::Occupancy, self::OccupancyByRoomType, self::Revenue, self::Tax, self::NonNationalGuests, self::DailyRevenue, self::DailyCharges, self::BookingPerformance, self::HistoryForecast, self::OnTheBooks, self::BookingChanges => ReportCategory::Revenue,
            self::Payments, self::FolioLedger, self::OutstandingBalance, self::DepositLiability, self::InvoiceSummary, self::AgentPayments => ReportCategory::Finance,
            self::MealCounts => ReportCategory::Kitchen,
            self::NightAuditHistory => ReportCategory::Audit,
        };
    }

    public function defaultOrientation(): PageOrientation
    {
        return match ($this) {
            self::Arrivals, self::Departures, self::InHouse, self::OccupancyByRoomType, self::Revenue, self::MealCounts, self::HousekeepingItems, self::HousekeepingLog, self::CheckedOut, self::Guests, self::AiChats, self::Reservations => PageOrientation::Portrait,
            self::Occupancy, self::FolioLedger, self::Tax, self::NightAuditHistory, self::OutstandingBalance, self::DepositLiability, self::InvoiceSummary, self::NonNationalGuests, self::PoliceReport, self::HousekeepingTasks, self::HouseStatus, self::BoatManifest, self::Payments, self::AgentPayments, self::DailyRevenue, self::DailyCharges, self::BookingPerformance, self::FacilityBookings, self::HistoryForecast, self::OnTheBooks, self::BookingChanges, self::TransferManifest => PageOrientation::Landscape,
        };
    }

    /**
     * The sort the page and the exports use when none is given or the sort column is hidden: a column key, with a
     * leading `-` for descending. Payments sorts by the date its `dateBasis` filters on.
     */
    public function defaultSort(?ReportGroup $group = null, PaymentDateBasis $dateBasis = PaymentDateBasis::Posted): string
    {
        return match ($this) {
            self::Payments => $group === ReportGroup::Staff ? 'staff' : ($dateBasis === PaymentDateBasis::Received ? 'received_on' : 'date'),
            self::Arrivals => 'arrival',
            self::Departures => 'departure',
            self::InHouse => 'room',
            self::Occupancy, self::DailyCharges, self::HistoryForecast => 'date',
            self::Revenue, self::Tax, self::DailyRevenue => 'period',
            self::FolioLedger, self::MealCounts, self::FacilityBookings, self::InvoiceSummary => 'date',
            self::NightAuditHistory => '-date',
            self::OutstandingBalance => '-days',
            self::DepositLiability, self::NonNationalGuests => 'arrival',
            self::PoliceReport => 'room',
            self::HousekeepingTasks => 'due',
            self::HousekeepingItems => 'room',
            self::HousekeepingLog => '-date',
            self::HouseStatus => 'group',
            self::AgentPayments => 'due_at',
            self::BoatManifest => 'departure',
            self::TransferManifest => 'pickup',
            self::CheckedOut => '-balance',
            self::Guests => 'full_name',
            self::AiChats => '-last_message',
            self::BookingPerformance => $group === ReportGroup::Day ? 'group' : '-revenue',
            self::OnTheBooks => 'date',
            self::OccupancyByRoomType => 'room_type',
            self::BookingChanges => 'changed_at',
            self::Reservations => 'stay',
        };
    }

    /**
     * The longest date range, counting both ends, for the grouping `$group` when the report takes one. Null for a report
     * of one date. Occupancy by room type by day stops at 62 days, where the report charts switch to months.
     */
    public function maxRangeDays(?ReportGroup $group = null): ?int
    {
        if ($this === self::OccupancyByRoomType && $group === ReportGroup::Day) {
            return 62;
        }

        return match ($this) {
            self::Arrivals, self::Departures, self::FolioLedger, self::MealCounts, self::NonNationalGuests, self::PoliceReport, self::CheckedOut, self::DailyCharges, self::HousekeepingLog, self::FacilityBookings => 31,
            self::InHouse, self::OutstandingBalance, self::DepositLiability, self::HousekeepingTasks, self::HousekeepingItems, self::HouseStatus, self::AgentPayments, self::BoatManifest, self::Guests, self::AiChats, self::TransferManifest => null,
            self::Occupancy, self::OccupancyByRoomType, self::Revenue, self::Payments, self::Tax, self::NightAuditHistory, self::DailyRevenue, self::BookingPerformance, self::HistoryForecast, self::OnTheBooks, self::BookingChanges, self::Reservations, self::InvoiceSummary => 366,
        };
    }

    /**
     * The values of `?group` the report takes, the first one being the default. Empty for a report that does not group.
     *
     * @return list<ReportGroup>
     */
    public function groups(): array
    {
        return match ($this) {
            self::Revenue, self::Tax, self::DailyRevenue => [ReportGroup::Day, ReportGroup::Month],
            self::Payments => [ReportGroup::Method, ReportGroup::Staff],
            self::BookingPerformance => [ReportGroup::RoomType, ReportGroup::Source, ReportGroup::RatePlan, ReportGroup::SalesPerson, ReportGroup::MarketSegment, ReportGroup::Company, ReportGroup::Status, ReportGroup::Day],
            self::OccupancyByRoomType => [ReportGroup::RoomType, ReportGroup::Day, ReportGroup::Month],
            default => [],
        };
    }

    /**
     * The options of the group picker. A group whose longest range is shorter than the range of `$filters` is shown but
     * not pickable.
     *
     * @return list<array{value: string, label: string, disabled: bool}>
     */
    public function groupOptions(ReportFilters $filters): array
    {
        return array_map(fn (ReportGroup $group): array => [
            'value' => $group->value,
            'label' => $group->label(),
            'disabled' => ($this->maxRangeDays($group) ?? PHP_INT_MAX) < $filters->days(),
        ], $this->groups());
    }

    /**
     * The quick dates of a range report, in the order shown, or null for the standard list (Today, Yesterday, This
     * week, Last week, This month, Last month, This year, Last 30 days). A preset longer than the longest range is
     * left out by the date picker.
     *
     * @return list<ReportDatePreset>|null
     */
    public function datePresets(): ?array
    {
        return match ($this) {
            self::MealCounts, self::FacilityBookings => [ReportDatePreset::Today, ReportDatePreset::Tomorrow, ReportDatePreset::Next7Days, ReportDatePreset::ThisWeek, ReportDatePreset::NextWeek],
            self::BoatManifest, self::HousekeepingItems, self::HouseStatus, self::TransferManifest => [ReportDatePreset::Today, ReportDatePreset::Tomorrow],
            self::OnTheBooks => [ReportDatePreset::Next7Days, ReportDatePreset::ThisWeek, ReportDatePreset::NextWeek, ReportDatePreset::ThisMonth],
            self::HistoryForecast => [ReportDatePreset::ThisMonth, ReportDatePreset::LastMonth, ReportDatePreset::Next7Days, ReportDatePreset::ThisWeek, ReportDatePreset::NextWeek, ReportDatePreset::Next3Months, ReportDatePreset::Next6Months, ReportDatePreset::Next12Months, ReportDatePreset::ThisYear],
            default => null,
        };
    }

    /**
     * The number of days a range report opens on when the URL has no dates, counted back from the business date and
     * including it. 1 is Today. The page sends the resulting `from` and `to`, so the quick dates list needs no change.
     */
    public function defaultDays(): int
    {
        return match ($this) {
            self::NightAuditHistory => 30,
            default => 1,
        };
    }

    /**
     * Whether the report opens on the whole month of the business date (past and future days) when the URL has no
     * dates, in place of `defaultDays()`.
     */
    public function opensOnMonth(): bool
    {
        return $this === self::HistoryForecast;
    }

    /**
     * The number of days a forward-looking report opens on when the URL has no dates, counted on from the business
     * date and including it, in place of `defaultDays()`. Null for a report that opens on past days.
     */
    public function opensForwardDays(): ?int
    {
        return $this === self::OnTheBooks ? 15 : null;
    }

    /**
     * Whether the report takes `?code`, a transaction code to list the lines of. Other reports ignore it.
     */
    public function hasCodeFilter(): bool
    {
        return $this === self::FolioLedger;
    }

    /**
     * Whether the report takes `?staff` (a user of the property) and `?refunds` (refunds only). Other reports ignore them.
     */
    public function hasPaymentFilters(): bool
    {
        return $this === self::Payments;
    }

    /**
     * Whether the report takes `?facilities` (facility ids, comma separated) and `?statuses` (booking statuses, comma
     * separated). Other reports ignore them.
     */
    public function hasFacilityFilters(): bool
    {
        return $this === self::FacilityBookings;
    }

    /**
     * Whether the report takes `?bucket` (a charge bucket). Other reports ignore it.
     */
    public function hasChargeFilters(): bool
    {
        return $this === self::DailyCharges;
    }

    /**
     * Whether the report takes `?search`: the reports whose rows carry a receipt, invoice, folio or booking number.
     * Its rows implement `SearchableReportRow` and its `rows()` runs `ReportSearch`. Other reports ignore it.
     */
    public function hasSearch(): bool
    {
        return in_array($this, [self::Payments, self::FolioLedger, self::DepositLiability, self::OutstandingBalance, self::DailyCharges, self::InvoiceSummary], true);
    }

    /**
     * Whether the report takes `?foreign` (foreign guests only). Other reports ignore it.
     */
    public function hasForeignFilter(): bool
    {
        return $this === self::PoliceReport;
    }

    /**
     * Whether the report takes `?no_boat` (the units with no boat trip in their direction, so the desk can follow
     * up). Other reports ignore it.
     */
    public function hasBoatNotSetFilter(): bool
    {
        return $this === self::Arrivals || $this === self::Departures;
    }

    /**
     * Whether the report takes `?direction` (Boat in or Boat out). Other reports ignore it.
     */
    public function hasDirectionFilter(): bool
    {
        return $this === self::BoatManifest;
    }

    /**
     * Whether the rows keep the order `rows()` gives, because sections are read in that order. The page and the
     * exports do not sort such a report.
     */
    public function hasFixedOrder(): bool
    {
        return in_array($this, [self::BoatManifest, self::HouseStatus, self::FacilityBookings, self::TransferManifest, self::Reservations, self::HistoryForecast, self::OccupancyByRoomType], true);
    }

    /**
     * Whether the PDF and the spreadsheet keep the sections in one table, each with its total row. The other reports
     * with sections print each on its own page and export flat.
     */
    public function joinsSections(): bool
    {
        return in_array($this, [self::HistoryForecast, self::OccupancyByRoomType], true);
    }

    /**
     * Whether the PDF wraps the headings, so many narrow figure columns fit the page. Past 14 columns the text is smaller too.
     */
    public function wrapsHeadings(): bool
    {
        return in_array($this, [self::Occupancy, self::HistoryForecast], true);
    }

    /**
     * The Pennant feature the report needs, or null when it is always on. While the feature is off the report is not in
     * the sidebar and its routes return 404.
     *
     * @return class-string|null
     */
    public function feature(): ?string
    {
        return match ($this) {
            self::BoatManifest, self::TransferManifest => Transportation::class,
            self::FacilityBookings => Facilities::class,
            self::AiChats => AiAssistant::class,
            default => null,
        };
    }

    /**
     * The Transportation mode the report needs on top of its feature, or null when any mode will do.
     */
    public function transportMode(): ?TransportMode
    {
        return match ($this) {
            self::BoatManifest => TransportMode::Boat,
            self::TransferManifest => TransportMode::Road,
            default => null,
        };
    }

    /**
     * Whether the report is on for the property: it needs no feature, or its feature (and its Transportation mode, if it
     * names one) is active for the property.
     */
    public function isAvailable(Property $property): bool
    {
        $feature = $this->feature();
        $mode = $this->transportMode();

        return ($feature === null || Feature::for($property)->active($feature))
            && ($mode === null || Transportation::allows($property, $mode));
    }

    /**
     * Whether the report shows ID numbers. The number is masked unless the user has `guests.view-documents`, and an
     * export that holds full numbers is written to the activity log.
     */
    public function showsIdentityNumbers(): bool
    {
        return in_array($this, [self::NonNationalGuests, self::PoliceReport], true);
    }

    /**
     * The key of the column the `tax:{code}` columns go before, or null for a report that has no tax columns:
     * Adjustments on Daily revenue, Total on Daily charges. `columnsFor()` and `ReportLayoutResolver` both use it.
     */
    public function taxColumnAnchor(): ?string
    {
        return match ($this) {
            self::DailyRevenue => 'adjustments',
            self::DailyCharges => 'total',
            default => null,
        };
    }

    /**
     * The columns of the report that are on for the property: `columns()` without the ones whose feature is off, and
     * without the private and dorm columns unless it has both kinds of room type. Daily
     * revenue and Daily charges also get one `tax:{code}` column for each tax of the property, before the column
     * `taxColumnAnchor()` names.
     *
     * @return list<ReportColumn>
     */
    public function columnsFor(Property $property): array
    {
        $columns = array_values(array_filter(
            $this->columns(),
            fn (ReportColumn $column): bool => ($column->feature === null || Feature::for($property)->active($column->feature))
                && ($column->transportMode === null || Transportation::allows($property, $column->transportMode)),
        ));

        if (array_filter($columns, fn (ReportColumn $column): bool => $column->splitsSellUnits) !== [] && ! $this->hasBothSellUnits($property)) {
            $columns = array_values(array_filter($columns, fn (ReportColumn $column): bool => ! $column->splitsSellUnits));
        }

        if (array_filter($columns, fn (ReportColumn $column): bool => $column->activityCrew) !== [] && ! $this->hasCrewedActivity($property)) {
            $columns = array_values(array_filter($columns, fn (ReportColumn $column): bool => ! $column->activityCrew));
        }

        $anchor = $this->taxColumnAnchor();

        if ($anchor === null) {
            return $columns;
        }

        $taxColumns = Tax::query()->where('property_id', $property->id)->orderBy('id')->get(['code', 'name'])
            ->map(fn (Tax $tax): ReportColumn => new ReportColumn("tax:{$tax->code}", $tax->name, ColumnAlign::Right, true, money: true))
            ->all();
        $at = array_search($anchor, array_column($columns, 'key'), true);

        array_splice($columns, $at === false ? count($columns) : $at, 0, $taxColumns);

        return $columns;
    }

    /**
     * Whether the property has private room types and dorm room types. Archived ones count: past dates have their figures.
     */
    private function hasBothSellUnits(Property $property): bool
    {
        return RoomType::query()->where('property_id', $property->id)->distinct()->count('sell_unit') > 1;
    }

    /**
     * Whether the property has an activity that needs a guide or a boat. Unavailable ones count: past dates have crews.
     */
    private function hasCrewedActivity(Property $property): bool
    {
        return Facility::query()->where('property_id', $property->id)->activities()
            ->where(fn (Builder $query) => $query->where('needs_guide', true)->orWhere('needs_boat', true))
            ->exists();
    }

    /**
     * The columns in their default order.
     *
     * @return list<ReportColumn>
     */
    public function columns(): array
    {
        return match ($this) {
            self::AgentPayments => [
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('company', __('Agent'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('stage', __('Stage'), ColumnAlign::Left, true),
                new ReportColumn('amount_due', __('Amount due'), ColumnAlign::Right, true, money: true),
                new ReportColumn('due_at', __('Due by'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
            ],
            self::HouseStatus => [
                new ReportColumn('group', __('Group'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('label', __('Type'), ColumnAlign::Left, true),
                new ReportColumn('pax', __('Pax'), ColumnAlign::Right, true),
                new ReportColumn('flags', __('Flags'), ColumnAlign::Left, true),
                new ReportColumn('remark', __('Remark'), ColumnAlign::Left, true),
                new ReportColumn('cleaning', __('Housekeeper'), ColumnAlign::Left, true),
            ],
            self::HousekeepingItems => [
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('pax', __('Pax'), ColumnAlign::Right, true),
                new ReportColumn('item', __('Item'), ColumnAlign::Left, true),
                new ReportColumn('quantity', __('Qty'), ColumnAlign::Right, true),
                new ReportColumn('action', __('Action'), ColumnAlign::Left, true),
                new ReportColumn('stay', __('Stay'), ColumnAlign::Left, true),
            ],
            self::HousekeepingLog => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, true),
                new ReportColumn('housekeeper', __('Housekeeper'), ColumnAlign::Left, true),
                new ReportColumn('in', __('Started'), ColumnAlign::Left, true),
                new ReportColumn('out', __('Finished'), ColumnAlign::Left, true),
                new ReportColumn('minutes', __('Minutes'), ColumnAlign::Right, true),
            ],
            self::BoatManifest => [
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('unit', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('lead_guest', __('Lead guest'), ColumnAlign::Left, true),
                new ReportColumn('agent', __('Booking source'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, true),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true),
                new ReportColumn('boat', __('Boat'), ColumnAlign::Left, true),
                new ReportColumn('crew', __('Boat asst'), ColumnAlign::Left, true),
                new ReportColumn('tick', __('Tick'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left, false),
                new ReportColumn('note', __('Note'), ColumnAlign::Left, false),
            ],
            self::TransferManifest => [
                new ReportColumn('pickup', __('Pick-up'), ColumnAlign::Left, true),
                new ReportColumn('direction', __('Direction'), ColumnAlign::Left, true),
                new ReportColumn('part', __('Part'), ColumnAlign::Left, true),
                new ReportColumn('route', __('Route'), ColumnAlign::Left, true),
                new ReportColumn('place', __('Place'), ColumnAlign::Left, true),
                new ReportColumn('handover', __('Handover'), ColumnAlign::Left, true),
                new ReportColumn('unit', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('lead_guest', __('Lead guest'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, true),
                new ReportColumn('party', __('Guests'), ColumnAlign::Left, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('total', __('Pax'), ColumnAlign::Right, true),
                new ReportColumn('bags', __('Bags'), ColumnAlign::Right, true),
                new ReportColumn('flight', __('Flight'), ColumnAlign::Left, true),
                new ReportColumn('mode', __('Type'), ColumnAlign::Left, true),
                new ReportColumn('vehicle', __('Vehicle'), ColumnAlign::Left, true),
                new ReportColumn('driver', __('Driver'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left, true),
                new ReportColumn('note', __('Note'), ColumnAlign::Left, true),
            ],
            self::CheckedOut => [
                new ReportColumn('reservation', __('Booking'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('checked_out_at', __('Checked out'), ColumnAlign::Left, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('billed', __('Billed to company'), ColumnAlign::Right, false, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, false),
                new ReportColumn('nights', __('Nights'), ColumnAlign::Right, false),
                new ReportColumn('unit', __('Room type / room'), ColumnAlign::Left, false),
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, false),
                new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, false),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('company', __('Company'), ColumnAlign::Left, false),
            ],
            self::DailyRevenue => [
                new ReportColumn('period', __('Date / month'), ColumnAlign::Left, true),
                new ReportColumn('bookings', __('Bookings'), ColumnAlign::Right, true),
                new ReportColumn('accommodation', __('Accommodation'), ColumnAlign::Right, true, money: true),
                new ReportColumn('day_use', __('Day use'), ColumnAlign::Right, true, money: true),
                new ReportColumn('fees', __('Fees'), ColumnAlign::Right, true, money: true),
                new ReportColumn('extras', __('Extras'), ColumnAlign::Right, true, money: true),
                new ReportColumn('adjustments', __('Adjustments'), ColumnAlign::Right, true, money: true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
            ],
            self::DailyCharges => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('charge', __('Charge'), ColumnAlign::Left, true),
                new ReportColumn('booking', __('Booking'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest / payer'), ColumnAlign::Left, true),
                new ReportColumn('base', __('Base'), ColumnAlign::Right, true, money: true),
                new ReportColumn('discount', __('Discount'), ColumnAlign::Right, true, money: true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('bucket', __('Bucket'), ColumnAlign::Left, false),
                new ReportColumn('folio', __('Folio'), ColumnAlign::Left, false),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, false),
                new ReportColumn('code', __('Code'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, false),
                new ReportColumn('staff', __('Staff'), ColumnAlign::Left, false),
            ],
            self::Arrivals => [
                new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, false),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, true),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, false),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, false),
                new ReportColumn('boat', __('Boat'), ColumnAlign::Left, true, Transportation::class, transportMode: TransportMode::Boat),
                new ReportColumn('pick_up', __('Pick-up'), ColumnAlign::Left, false, Transportation::class, transportMode: TransportMode::Road),
                new ReportColumn('drop_off', __('Drop-off'), ColumnAlign::Left, false, Transportation::class, transportMode: TransportMode::Road),
                new ReportColumn('nights', __('Nights'), ColumnAlign::Right, true),
                new ReportColumn('unit', __('Room type / room'), ColumnAlign::Left, true),
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, false),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, false),
                new ReportColumn('rate', __('Rate'), ColumnAlign::Right, false, money: true),
                new ReportColumn('rate_plan', __('Rate plan'), ColumnAlign::Left, false),
                new ReportColumn('meal_plan', __('Meal plan'), ColumnAlign::Left, false),
                new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, false),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('company', __('Company'), ColumnAlign::Left, false),
                new ReportColumn('source', __('Booking source'), ColumnAlign::Left, false),
                new ReportColumn('market_segment', __('Market segment'), ColumnAlign::Left, false),
                new ReportColumn('sales_person', __('Sales person'), ColumnAlign::Left, false),
                new ReportColumn('booked_by', __('Booked by'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('billed', __('Billed to company'), ColumnAlign::Right, false, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
                new ReportColumn('housekeeping_remarks', RemarkKind::Housekeeping->label(), ColumnAlign::Left, false),
                new ReportColumn('dietary_remarks', RemarkKind::Dietary->label(), ColumnAlign::Left, false),
                new ReportColumn('package_remarks', RemarkKind::Package->label(), ColumnAlign::Left, false),
                new ReportColumn('payment_remarks', RemarkKind::Payment->label(), ColumnAlign::Left, false),
            ],
            self::Departures => [
                new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, true),
                new ReportColumn('boat', __('Boat'), ColumnAlign::Left, true, Transportation::class, transportMode: TransportMode::Boat),
                new ReportColumn('nights', __('Nights'), ColumnAlign::Right, true),
                new ReportColumn('unit', __('Room type / room'), ColumnAlign::Left, true),
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, false),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, false),
                new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, false),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('company', __('Company'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('billed', __('Billed to company'), ColumnAlign::Right, false, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
            ],
            self::InHouse => [
                new ReportColumn('reservation', __('Reservation no.'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, false),
                new ReportColumn('stay', __('Stay'), ColumnAlign::Left, true),
                new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('company', __('Company'), ColumnAlign::Left, false),
                new ReportColumn('meal_plan', __('Meal plan'), ColumnAlign::Left, false),
                new ReportColumn('dietary_remarks', RemarkKind::Dietary->label(), ColumnAlign::Left, false),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('billed', __('Billed to company'), ColumnAlign::Right, false, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
            ],
            self::OccupancyByRoomType => [
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, true),
                new ReportColumn('available', __('Available nights'), ColumnAlign::Right, true),
                new ReportColumn('sold', __('Sold nights'), ColumnAlign::Right, true),
                new ReportColumn('pax', __('Guest nights'), ColumnAlign::Right, true),
                new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right, true),
            ],
            self::Occupancy => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('available', __('Rooms available'), ColumnAlign::Right, true),
                new ReportColumn('sold', __('Rooms sold'), ColumnAlign::Right, true),
                new ReportColumn('checkin_rooms', __('Check-in rooms'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('checkin_pax', __('Check-in pax'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('checkout_rooms', __('Check-out rooms'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('checkout_pax', __('Check-out pax'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('staying_rooms', __('Staying on rooms'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('staying_pax', __('Staying on pax'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('pax', __('Total pax'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('private_rooms', __('Private rooms'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('private_pax', __('Private room pax'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('dorm_beds', __('Shared dorm beds'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('private_occupancy', __('Private room %'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('dorm_occupancy', __('Shared dorm %'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right, true),
                new ReportColumn('breakfast_pax', __('Pax with breakfast'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('no_breakfast_pax', __('Pax without breakfast'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('lunch_pax', __('Pax with lunch'), ColumnAlign::Right, false),
                new ReportColumn('dinner_pax', __('Pax with dinner'), ColumnAlign::Right, false),
                new ReportColumn('adr', __('ADR'), ColumnAlign::Right, false, money: true),
                new ReportColumn('revpar', __('RevPAR'), ColumnAlign::Right, false, money: true),
                new ReportColumn('revenue', __('Room revenue'), ColumnAlign::Right, false, money: true),
                new ReportColumn('day_use_sold', __('Day use sold'), ColumnAlign::Right, false),
                new ReportColumn('day_use_revenue', __('Day use revenue'), ColumnAlign::Right, false, money: true),
                new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right, false),
                new ReportColumn('departures', __('Departures'), ColumnAlign::Right, false),
                new ReportColumn('noshows', __('No-shows'), ColumnAlign::Right, false),
                new ReportColumn('guests', __('In-house guests'), ColumnAlign::Right, false),
            ],
            self::Revenue => [
                new ReportColumn('period', __('Date / month'), ColumnAlign::Left, true),
                new ReportColumn('code', __('Code'), ColumnAlign::Left, true),
                new ReportColumn('description', __('Description'), ColumnAlign::Left, true),
                new ReportColumn('lines', __('Lines'), ColumnAlign::Right, true),
                new ReportColumn('quantity', __('Quantity sold'), ColumnAlign::Right, true),
                new ReportColumn('amount', __('Amount'), ColumnAlign::Right, true, money: true),
            ],
            self::Payments => [
                new ReportColumn('date', __('Posted on'), ColumnAlign::Left, true),
                new ReportColumn('received_on', __('Received on'), ColumnAlign::Left, true),
                new ReportColumn('receipt', __('Receipt no.'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('payer', __('Reservation / company'), ColumnAlign::Left, true),
                new ReportColumn('folio', __('Folio no.'), ColumnAlign::Left, true),
                new ReportColumn('invoice', __('Invoice no.'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest / company'), ColumnAlign::Left, true),
                new ReportColumn('method', __('Method'), ColumnAlign::Left, true),
                new ReportColumn('remarks', __('Reference / notes'), ColumnAlign::Left, true),
                new ReportColumn('reference', __('Reference'), ColumnAlign::Left, false),
                new ReportColumn('notes', __('Notes'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('staff', __('Staff'), ColumnAlign::Left, true),
                new ReportColumn('amount', __('Amount'), ColumnAlign::Right, true, money: true),
                new ReportColumn('refund_of', __('Original receipt'), ColumnAlign::Left, false),
            ],
            self::FolioLedger => [
                new ReportColumn('date', __('Posting date'), ColumnAlign::Left, true),
                new ReportColumn('folio', __('Folio'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest / payer'), ColumnAlign::Left, true),
                new ReportColumn('code', __('Code'), ColumnAlign::Left, true),
                new ReportColumn('description', __('Description'), ColumnAlign::Left, true),
                new ReportColumn('kind', __('Kind'), ColumnAlign::Left, true),
                new ReportColumn('staff', __('Staff'), ColumnAlign::Left, true),
                new ReportColumn('amount', __('Amount'), ColumnAlign::Right, true, money: true),
                new ReportColumn('service_date', __('Service date'), ColumnAlign::Left, false),
            ],
            self::Tax => [
                new ReportColumn('period', __('Date / month'), ColumnAlign::Left, true),
                new ReportColumn('tax', __('Tax'), ColumnAlign::Left, true),
                new ReportColumn('registration', __('Registration no.'), ColumnAlign::Left, false),
                new ReportColumn('lines', __('Lines'), ColumnAlign::Right, true),
                new ReportColumn('base', __('Base'), ColumnAlign::Right, true, money: true),
                new ReportColumn('amount', __('Tax amount'), ColumnAlign::Right, true, money: true),
            ],
            self::FacilityBookings => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('time', __('Time'), ColumnAlign::Left, true),
                new ReportColumn('facility', __('Facility'), ColumnAlign::Left, true),
                new ReportColumn('guide', __('Guide'), ColumnAlign::Left, true, activityCrew: true),
                new ReportColumn('boatman', __('Boatman'), ColumnAlign::Left, true, activityCrew: true),
                new ReportColumn('boat', __('Boat'), ColumnAlign::Left, true, activityCrew: true),
                new ReportColumn('owner', __('Guest / event'), ColumnAlign::Left, true),
                new ReportColumn('party', __('Guests'), ColumnAlign::Left, true),
                new ReportColumn('ref', __('Room / no.'), ColumnAlign::Left, true),
                new ReportColumn('quantity', __('Qty'), ColumnAlign::Right, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('dietary', RemarkKind::Dietary->label(), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, true),
                new ReportColumn('folio', __('Charge to'), ColumnAlign::Left, false),
                new ReportColumn('amount', __('Amount'), ColumnAlign::Right, false, money: true),
                new ReportColumn('notes', __('Notes'), ColumnAlign::Left, false),
            ],
            self::MealCounts => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('meal', __('Meal'), ColumnAlign::Left, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, true),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true),
            ],
            self::NightAuditHistory => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('trigger', __('Trigger'), ColumnAlign::Left, true),
                new ReportColumn('run_by', __('Run by'), ColumnAlign::Left, true),
                new ReportColumn('started', __('Started'), ColumnAlign::Left, true),
                new ReportColumn('started_date', __('Started date'), ColumnAlign::Left, false),
                new ReportColumn('started_time', __('Started time'), ColumnAlign::Left, false),
                new ReportColumn('completed', __('Completed'), ColumnAlign::Left, true),
                new ReportColumn('completed_date', __('Completed date'), ColumnAlign::Left, false),
                new ReportColumn('completed_time', __('Completed time'), ColumnAlign::Left, false),
                new ReportColumn('forced', __('Forced'), ColumnAlign::Left, true),
                new ReportColumn('exceptions', __('Exceptions (open / total)'), ColumnAlign::Right, true),
                new ReportColumn('exceptions_open', __('Open exceptions'), ColumnAlign::Right, false),
                new ReportColumn('exceptions_total', __('Exceptions'), ColumnAlign::Right, false),
                new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right, true),
                new ReportColumn('revenue', __('Room revenue'), ColumnAlign::Right, true, money: true),
                new ReportColumn('packet', __('Packet'), ColumnAlign::Left, true),
            ],
            self::OutstandingBalance => [
                new ReportColumn('folio', __('Folio'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('payer', __('Guest / payer'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('charges', __('Charges'), ColumnAlign::Right, true, money: true),
                new ReportColumn('payments', __('Payments'), ColumnAlign::Right, true, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
                new ReportColumn('days', __('Days since departure'), ColumnAlign::Right, true),
            ],
            self::DepositLiability => [
                new ReportColumn('folio', __('Folio'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('payer', __('Guest / payer'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('received', __('Received'), ColumnAlign::Right, true, money: true),
                new ReportColumn('refunded', __('Refunded'), ColumnAlign::Right, true, money: true),
                new ReportColumn('charged', __('Charged'), ColumnAlign::Right, true, money: true),
                new ReportColumn('deposit', __('Security deposit'), ColumnAlign::Right, true, money: true),
                new ReportColumn('held', __('Held'), ColumnAlign::Right, true, money: true),
            ],
            self::InvoiceSummary => [
                new ReportColumn('invoice', __('Invoice no.'), ColumnAlign::Left, true),
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('kind', __('Type'), ColumnAlign::Left, false),
                new ReportColumn('folio', __('Folio'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('bill_to', __('Bill to'), ColumnAlign::Left, true),
                new ReportColumn('staff', __('Issued by'), ColumnAlign::Left, false),
                new ReportColumn('charges', __('Charges'), ColumnAlign::Right, true, money: true),
                new ReportColumn('tax', __('Tax'), ColumnAlign::Right, true, money: true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('city_ledger', __('City ledger'), ColumnAlign::Right, true, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
            ],
            self::NonNationalGuests => [
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('nationality', __('Nationality'), ColumnAlign::Left, true),
                new ReportColumn('identity', __('ID'), ColumnAlign::Left, true),
                new ReportColumn('id_type', __('ID type'), ColumnAlign::Left, false),
                new ReportColumn('id_number', __('ID number'), ColumnAlign::Left, false),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, false),
                new ReportColumn('nights', __('Nights'), ColumnAlign::Right, true),
                new ReportColumn('guests', __('Adults / children'), ColumnAlign::Right, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('tourism_tax', __('Tourism tax'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid_elsewhere', __('Paid elsewhere'), ColumnAlign::Left, true),
            ],
            self::PoliceReport => [
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('nationality', __('Nationality'), ColumnAlign::Left, true),
                new ReportColumn('gender', __('Gender'), ColumnAlign::Left, true),
                new ReportColumn('date_of_birth', __('Date of birth'), ColumnAlign::Left, true),
                new ReportColumn('identity', __('ID'), ColumnAlign::Left, true),
                new ReportColumn('id_type', __('ID type'), ColumnAlign::Left, false),
                new ReportColumn('id_number', __('ID number'), ColumnAlign::Left, false),
                new ReportColumn('address', __('Address'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, false),
                new ReportColumn('checked_in_at', __('Checked in'), ColumnAlign::Left, true),
                new ReportColumn('checked_in_date', __('Checked in date'), ColumnAlign::Left, false),
                new ReportColumn('checked_in_time', __('Checked in time'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, false),
                new ReportColumn('checked_out_at', __('Checked out'), ColumnAlign::Left, true),
                new ReportColumn('checked_out_date', __('Checked out date'), ColumnAlign::Left, false),
                new ReportColumn('checked_out_time', __('Checked out time'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
            ],
            self::HousekeepingTasks => [
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('room_group', __('Group'), ColumnAlign::Left, false),
                new ReportColumn('unit', __('Type / room'), ColumnAlign::Left, false),
                new ReportColumn('room_type', __('Room type'), ColumnAlign::Left, false),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('stay', __('Reservation Status'), ColumnAlign::Left, true),
                new ReportColumn('pax', __('Pax'), ColumnAlign::Left, true),
                new ReportColumn('adults', __('Adults'), ColumnAlign::Right, false),
                new ReportColumn('children', __('Children'), ColumnAlign::Right, false),
                new ReportColumn('arrival', __('Arrival'), ColumnAlign::Left, true),
                new ReportColumn('arrival_date', __('Arrival date'), ColumnAlign::Left, false),
                new ReportColumn('arrival_time', __('Arrival time'), ColumnAlign::Left, false),
                new ReportColumn('departure', __('Departure'), ColumnAlign::Left, true),
                new ReportColumn('departure_date', __('Departure date'), ColumnAlign::Left, false),
                new ReportColumn('departure_time', __('Departure time'), ColumnAlign::Left, false),
                new ReportColumn('assigned', __('Housekeeper'), ColumnAlign::Left, true),
                new ReportColumn('remarks', __('Notes'), ColumnAlign::Left, true),
                new ReportColumn('remark', __('Remark'), ColumnAlign::Left, false),
                new ReportColumn('system_reason', __('Reason'), ColumnAlign::Left, false),
                new ReportColumn('flags', __('Flags'), ColumnAlign::Left, false),
                new ReportColumn('priority', __('Priority'), ColumnAlign::Left, false),
                new ReportColumn('do_not_disturb', __('Do not disturb'), ColumnAlign::Left, false),
                new ReportColumn('needs_maintenance', __('Maintenance'), ColumnAlign::Left, false),
            ],
            self::Reservations => [
                new ReportColumn('reference', __('Reference'), ColumnAlign::Left, true),
                new ReportColumn('booker', __('Booker'), ColumnAlign::Left, true),
                new ReportColumn('stay', __('Stay'), ColumnAlign::Left, true),
                new ReportColumn('units', __('Units'), ColumnAlign::Left, true),
                new ReportColumn('rooms', __('Rooms'), ColumnAlign::Left, true),
                new ReportColumn('source', __('Source'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('total', __('Total'), ColumnAlign::Right, true, money: true),
                new ReportColumn('paid', __('Paid'), ColumnAlign::Right, true, money: true),
                new ReportColumn('balance', __('Balance'), ColumnAlign::Right, true, money: true),
                new ReportColumn('billed', __('Billed'), ColumnAlign::Right, false, money: true),
                new ReportColumn('market_segment', __('Market segment'), ColumnAlign::Left, false),
                new ReportColumn('sales_person', __('Sales person'), ColumnAlign::Left, false),
                new ReportColumn('company', __('Company'), ColumnAlign::Left, false),
                new ReportColumn('meal_plan', __('Meal plan'), ColumnAlign::Left, false),
                new ReportColumn('housekeeping_remarks', RemarkKind::Housekeeping->label(), ColumnAlign::Left, false),
                new ReportColumn('dietary_remarks', RemarkKind::Dietary->label(), ColumnAlign::Left, true),
                new ReportColumn('package_remarks', RemarkKind::Package->label(), ColumnAlign::Left, false),
                new ReportColumn('payment_remarks', RemarkKind::Payment->label(), ColumnAlign::Left, false),
            ],
            self::Guests => [
                new ReportColumn('full_name', __('Name'), ColumnAlign::Left, true),
                new ReportColumn('email', __('Email'), ColumnAlign::Left, true),
                new ReportColumn('phone', __('Phone'), ColumnAlign::Left, true),
                new ReportColumn('nationality', __('Nationality'), ColumnAlign::Left, true),
                new ReportColumn('tags', __('Tags'), ColumnAlign::Left, true),
                new ReportColumn('last_visit', __('Last visit'), ColumnAlign::Left, true),
                new ReportColumn('stays', __('Stays'), ColumnAlign::Right, true),
                new ReportColumn('spend', __('Spend'), ColumnAlign::Right, true, money: true),
                new ReportColumn('created_at', __('Added'), ColumnAlign::Left, true),
            ],
            self::AiChats => [
                new ReportColumn('last_message', __('Last message'), ColumnAlign::Left, true),
                new ReportColumn('thread_id', __('Thread ID'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('whatsapp', __('WhatsApp'), ColumnAlign::Left, true),
                new ReportColumn('place', __('Place'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('summary', __('Summary'), ColumnAlign::Left, true),
                new ReportColumn('status', __('Status'), ColumnAlign::Left, true),
                new ReportColumn('turns', __('Turns'), ColumnAlign::Right, false),
                new ReportColumn('handed_over', __('Handed over'), ColumnAlign::Left, true),
            ],
            self::HistoryForecast => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('basis', __('Basis'), ColumnAlign::Left, true),
                new ReportColumn('available', __('Available'), ColumnAlign::Right, true),
                new ReportColumn('sold', __('Occupied'), ColumnAlign::Right, true),
                new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('complimentary', __('Complimentary'), ColumnAlign::Right, true),
                new ReportColumn('house_use', __('House use'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('private_occupancy', __('Private room %'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('dorm_occupancy', __('Shared dorm %'), ColumnAlign::Right, true, joinsSavedLayouts: false, splitsSellUnits: true),
                new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right, true),
                new ReportColumn('adr', __('ADR'), ColumnAlign::Right, true, money: true),
                new ReportColumn('revpar', __('RevPAR'), ColumnAlign::Right, true, money: true),
                new ReportColumn('pax', __('Pax'), ColumnAlign::Right, true),
                new ReportColumn('room_charges', __('Room revenue'), ColumnAlign::Right, true, money: true),
                new ReportColumn('food_revenue', __('F&B revenue'), ColumnAlign::Right, true, money: true, joinsSavedLayouts: false),
                new ReportColumn('other_revenue', __('Other revenue'), ColumnAlign::Right, true, money: true, joinsSavedLayouts: false),
                new ReportColumn('extra_charges', __('Extra charges'), ColumnAlign::Right, false, money: true),
                new ReportColumn('tax', __('Tax'), ColumnAlign::Right, true, money: true),
                new ReportColumn('receipts', __('Receipts'), ColumnAlign::Right, false, money: true),
                new ReportColumn('departures', __('Departures'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('day_use', __('Day use'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('no_shows', __('No-show'), ColumnAlign::Right, true, joinsSavedLayouts: false),
                new ReportColumn('out_of_order', __('Out of order'), ColumnAlign::Right, true, joinsSavedLayouts: false),
            ],
            self::OnTheBooks => [
                new ReportColumn('date', __('Date'), ColumnAlign::Left, true),
                new ReportColumn('in_house', __('In-house'), ColumnAlign::Right, true),
                new ReportColumn('arrivals', __('Arrivals'), ColumnAlign::Right, true),
                new ReportColumn('departures', __('Departures'), ColumnAlign::Right, true),
                new ReportColumn('group_arrivals', __('Group arrivals'), ColumnAlign::Right, true),
                new ReportColumn('rooms_on_books', __('Rooms on books'), ColumnAlign::Right, true),
                new ReportColumn('complimentary', __('Complimentary'), ColumnAlign::Right, false),
                new ReportColumn('available', __('Available rooms'), ColumnAlign::Right, false),
                new ReportColumn('occupancy', __('Occupancy %'), ColumnAlign::Right, true),
                new ReportColumn('arr', __('ARR'), ColumnAlign::Right, true, money: true),
                new ReportColumn('room_revenue', __('Room revenue'), ColumnAlign::Right, true, money: true),
            ],
            self::BookingChanges => [
                new ReportColumn('kind', __('Change'), ColumnAlign::Left, true),
                new ReportColumn('changed_at', __('Time'), ColumnAlign::Left, true),
                new ReportColumn('reservation', __('Reservation'), ColumnAlign::Left, true),
                new ReportColumn('guest', __('Guest'), ColumnAlign::Left, true),
                new ReportColumn('room', __('Room'), ColumnAlign::Left, true),
                new ReportColumn('previous_arrival', __('Original check-in'), ColumnAlign::Left, true),
                new ReportColumn('previous_departure', __('Original check-out'), ColumnAlign::Left, true),
                new ReportColumn('arrival', __('Check-in'), ColumnAlign::Left, true),
                new ReportColumn('departure', __('Check-out'), ColumnAlign::Left, true),
                new ReportColumn('nights', __('Nights'), ColumnAlign::Right, true),
                new ReportColumn('rate', __('Rate'), ColumnAlign::Right, true, money: true),
                new ReportColumn('revenue', __('Revenue'), ColumnAlign::Right, true, money: true),
                new ReportColumn('nights_change', __('Room nights change'), ColumnAlign::Right, true),
                new ReportColumn('revenue_change', __('Revenue change'), ColumnAlign::Right, true, money: true),
                new ReportColumn('rate_plan', __('Rate plan'), ColumnAlign::Left, false),
                new ReportColumn('group', __('Group'), ColumnAlign::Left, false),
                new ReportColumn('source', __('Source'), ColumnAlign::Left, true),
                new ReportColumn('booked_by', __('Booked by'), ColumnAlign::Left, true),
                new ReportColumn('reason', __('Reason'), ColumnAlign::Left, true),
            ],
            self::BookingPerformance => [
                new ReportColumn('group', __('Group'), ColumnAlign::Left, true),
                new ReportColumn('bookings', __('Bookings'), ColumnAlign::Right, true),
                new ReportColumn('room_nights', __('Room nights'), ColumnAlign::Right, true),
                new ReportColumn('revenue', __('Revenue'), ColumnAlign::Right, true, money: true),
                new ReportColumn('adr', __('ADR'), ColumnAlign::Right, true, money: true),
                new ReportColumn('lead_time', __('Lead time (days)'), ColumnAlign::Right, true),
            ],
        };
    }

    /**
     * Whether the report is listed in the Reports sidebar. Housekeeping tasks is the board's print sheet, opened from
     * the Housekeeping page, and has no page of its own. The tabs of a `TabbedReport` (Guest list, Daily report, Occupancy and
     * Housekeeping) are reached through that page,
     * except Payments, which keeps its own entry. House status sits in the Front desk sidebar. Boat manifest is the export key of the Boat Trips board and has no page.
     * Guests holds the column layout of the guest list and is not a report, and AiChats that of Chat handovers.
     */
    /**
     * Whether group mode can run the report for every property at once (Group › Property reports). Left out: reports
     * that need a filter of one property (a transaction code, a staff member, a boat or facility pick), that show ID
     * numbers, and the ones group mode already adds up its own way (History & forecast, Rooms on books).
     */
    public function runsInGroup(): bool
    {
        return in_array($this, [
            self::Arrivals, self::Departures, self::InHouse, self::CheckedOut, self::Occupancy, self::Revenue,
            self::DailyRevenue, self::Payments, self::Tax, self::OutstandingBalance, self::DepositLiability,
            self::AgentPayments, self::MealCounts, self::NightAuditHistory, self::HousekeepingTasks, self::BookingChanges,
        ], true);
    }

    public function listedInReportsMenu(): bool
    {
        return ! in_array($this, [self::HousekeepingTasks, self::Occupancy, self::OccupancyByRoomType, self::Arrivals, self::Departures, self::InHouse, self::CheckedOut, self::DailyRevenue, self::DailyCharges, self::HousekeepingItems, self::HousekeepingLog, self::HouseStatus, self::BoatManifest, self::Guests, self::AiChats, self::OnTheBooks, self::BookingChanges, self::TransferManifest, self::Reservations], true);
    }

    /**
     * Whether the key has the PDF, spreadsheet and Preview PDF routes. Guests holds only the guest list column layout:
     * a file of every guest's email and phone is not offered. See docs/11-guests/01-guest-profiles.md#guest-list-layout.
     * AiChats holds only the Chat handovers column layout, for the same reason (WhatsApp numbers).
     */
    public function hasExports(): bool
    {
        return ! in_array($this, [self::Guests, self::AiChats], true);
    }

    /**
     * The slugs of the keys that have exports, for the export and preview route constraints.
     *
     * @return list<string>
     */
    public static function exportableValues(): array
    {
        return array_values(array_map(
            fn (self $key): string => $key->value,
            array_filter(self::cases(), fn (self $key): bool => $key->hasExports()),
        ));
    }

    /**
     * The sidebar icon name, one of the names in `resources/js/lib/navigation.ts`.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Arrivals => 'calendar-check',
            self::Departures => 'door-open',
            self::InHouse => 'users',
            self::Occupancy, self::OccupancyByRoomType => 'percent',
            self::Revenue => 'chart-column',
            self::Payments => 'credit-card',
            self::FolioLedger => 'receipt',
            self::Tax => 'landmark',
            self::MealCounts => 'utensils',
            self::NightAuditHistory => 'moon',
            self::OutstandingBalance => 'wallet',
            self::DepositLiability => 'shield',
            self::InvoiceSummary => 'file-text',
            self::NonNationalGuests => 'users',
            self::PoliceReport => 'id-card',
            self::HousekeepingTasks => 'bed',
            self::HousekeepingItems => 'spray-can',
            self::HousekeepingLog => 'clock',
            self::HouseStatus => 'layout-grid',
            self::AgentPayments => 'wallet',
            self::BoatManifest => 'ship',
            self::CheckedOut => 'door-open',
            self::DailyRevenue => 'chart-column',
            self::DailyCharges => 'receipt',
            self::Guests => 'users',
            self::AiChats => 'bot',
            self::BookingPerformance => 'activity',
            self::FacilityBookings => 'tent',
            self::TransferManifest => 'bus',
            self::HistoryForecast => 'chart-gantt',
            self::OnTheBooks => 'calendar-range',
            self::BookingChanges => 'calendar-range',
            self::Reservations => 'calendar-check',
        };
    }

    public function report(): Report
    {
        return match ($this) {
            self::Arrivals => app(ArrivalsReport::class),
            self::Departures => app(DeparturesReport::class),
            self::InHouse => app(InHouseReport::class),
            self::Occupancy => app(OccupancyReport::class),
            self::OccupancyByRoomType => app(OccupancyByRoomTypeReport::class),
            self::Revenue => app(RevenueReport::class),
            self::Payments => app(PaymentsReport::class),
            self::FolioLedger => app(FolioLedgerReport::class),
            self::Tax => app(TaxReport::class),
            self::MealCounts => app(MealCountsReport::class),
            self::NightAuditHistory => app(NightAuditHistoryReport::class),
            self::OutstandingBalance => app(OutstandingBalanceReport::class),
            self::DepositLiability => app(DepositLiabilityReport::class),
            self::InvoiceSummary => app(InvoiceSummaryReport::class),
            self::NonNationalGuests => app(NonNationalGuestsReport::class),
            self::PoliceReport => app(PoliceReport::class),
            self::HousekeepingTasks => app(HousekeepingTasksReport::class),
            self::HousekeepingItems => app(HousekeepingItemsReport::class),
            self::HousekeepingLog => app(HousekeepingLogReport::class),
            self::HouseStatus => app(HouseStatusReport::class),
            self::AgentPayments => app(AgentPaymentsReport::class),
            self::BoatManifest => app(BoatManifestReport::class),
            self::CheckedOut => app(CheckedOutReport::class),
            self::DailyRevenue => app(DailyRevenueReport::class),
            self::DailyCharges => app(DailyChargesReport::class),
            self::BookingPerformance => app(BookingPerformanceReport::class),
            self::FacilityBookings => app(FacilityBookingsReport::class),
            self::TransferManifest => app(TransferManifestReport::class),
            self::HistoryForecast => app(HistoryForecastReport::class),
            self::OnTheBooks => app(RoomsOnBooksReport::class),
            self::BookingChanges => app(BookingChangesReport::class),
            self::Reservations => app(ReservationsReport::class),
            self::Guests => throw new LogicException('Guests has no report rows: it holds only the guest list column layout.'),
            self::AiChats => throw new LogicException('AiChats has no report rows: it holds only the Chat handovers column layout.'),
        };
    }

    /**
     * The total row of the rows given, or null when the report has none.
     *
     * @param  list<ReportRow>  $rows
     */
    public function totals(array $rows): ?ReportTotals
    {
        $report = $this->report();

        return $report instanceof HasTotals ? $report->totals($rows) : null;
    }

    /**
     * The note under the report title, or null when the report has none.
     */
    public function note(Property $property, ReportFilters $filters): ?string
    {
        $report = $this->report();

        return $report instanceof HasNote ? $report->note($property, $filters) : null;
    }

    /**
     * The summary table under the report, or null when the report has none.
     *
     * @param  list<ReportRow>  $rows
     */
    public function breakdown(Property $property, array $rows, ReportFilters $filters): ?ReportBreakdown
    {
        $report = $this->report();

        return $report instanceof HasBreakdown ? $report->breakdown($property, $rows, $filters) : null;
    }

    /**
     * The sections of the rows given, each with its heading and subtotal, or null when the report has none.
     *
     * @param  list<ReportRow>  $rows
     * @return list<ReportSection>|null
     */
    public function sections(array $rows, ReportFilters $filters): ?array
    {
        $report = $this->report();

        return $report instanceof HasSections ? $report->sections($rows, $filters) : null;
    }
}
