<?php

namespace App\Http\Requests\Reports;

use App\Data\Reports\ReportFilters;
use App\Data\Reservations\ReservationListFiltersData;
use App\Enums\ChargeBucket;
use App\Enums\FacilityBookingOwner;
use App\Enums\FacilityBookingsTab;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Enums\PaymentDateBasis;
use App\Enums\ReportGroup;
use App\Enums\ReportKey;
use App\Enums\TabbedReport;
use App\Enums\TransportDirection;
use App\Enums\TransportMode;
use App\Features\Transportation;
use App\Models\Property;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;
use App\Services\Reservations\ReservationDirectory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The dates of a report page: `from` and `to` in the URL, both included. A missing date falls back to the other
 * date, and with none the report opens on the open business date, or on the days up to it that `ReportKey::defaultDays()` gives
 * (the month with `opensOnMonth()`, the days from it with `opensForwardDays()`). The range may not be longer than the report allows.
 * A report of one date (`maxRangeDays()` is null) takes a single `date` instead and uses it as both ends.
 * A report that groups its rows (`ReportKey::groups()`) also takes `group`, which must be one of its groups and falls
 * back to the first. Other reports ignore `group`.
 * A report that filters by transaction code (`ReportKey::hasCodeFilter()`) also takes `code`, which must be a code of
 * the property. Other reports ignore `code`.
 * A report with payment filters (`ReportKey::hasPaymentFilters()`) also takes `staff`, which must be a user of the
 * property, `refunds` (1 for refunds only) and `dates` (`posted` or `received`). Other reports ignore them.
 * A report with charge filters (`ReportKey::hasChargeFilters()`, Daily report › Charges) also takes `bucket` (a
 * `ChargeBucket`). Other reports ignore it.
 * A report with a search (`ReportKey::hasSearch()`) also takes `search` (at most 100 characters). Other reports ignore it.
 * A report with a foreign filter (`ReportKey::hasForeignFilter()`, the Police report) also takes `foreign` (1 for foreign
 * guests only). Other reports ignore it.
 * A report with a Boat not set filter (`ReportKey::hasBoatNotSetFilter()`, Arrivals and Departures) also takes `no_boat`
 * (1 for the units with no boat trip in their direction). It applies only when the property uses boats.
 * A report with facility filters (`ReportKey::hasFacilityFilters()`, Facility bookings) also takes `facilities` (facility
 * ids, comma separated), `statuses` (`FacilityBookingStatus` values, comma separated) and `owner` (a
 * `FacilityBookingOwner`: room or event). Unknown values are dropped.
 * Reservations also reads the reservations list filters and sort (`filter[...]`, `sort`), like the list page.
 * The report is the `{report}` route parameter, or the slug after `reports.` in the route name. On a `TabbedReport`
 * page it is the report of the `?tab` (the first tab when the value is not a tab).
 */
class ReportFiltersRequest extends FormRequest
{
    /**
     * The `can:reports.view` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $groups = $this->reportKey()->groups();

        return [
            ...($this->reportKey()->maxRangeDays() === null
                ? ['date' => ['nullable', 'date_format:Y-m-d']]
                : ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]),
            ...($this->reportKey()->hasCodeFilter() ? ['code' => ['nullable', 'string', Rule::exists('transaction_codes', 'code')->where('property_id', $this->property()->id)]] : []),
            ...($this->reportKey()->hasPaymentFilters() ? [
                'staff' => ['nullable', 'integer', Rule::exists('property_memberships', 'user_id')->where('property_id', $this->property()->id)],
                'refunds' => ['nullable', 'boolean'],
                'dates' => ['nullable', Rule::enum(PaymentDateBasis::class)],
            ] : []),
            ...($this->reportKey()->hasForeignFilter() ? ['foreign' => ['nullable', 'boolean']] : []),
            ...($this->reportKey()->hasBoatNotSetFilter() ? ['no_boat' => ['nullable', 'boolean']] : []),
            ...($this->reportKey()->hasChargeFilters() ? ['bucket' => ['nullable', Rule::enum(ChargeBucket::class)]] : []),
            ...($this->reportKey()->hasSearch() ? ['search' => ['nullable', 'string', 'max:100']] : []),
            ...($this->reportKey()->hasDirectionFilter() ? [
                'direction' => ['nullable', Rule::in([...array_column(TransportDirection::cases(), 'value'), 'both'])],
                'boat_group' => ['nullable', Rule::in(['scheduled', 'other'])],
            ] : []),
            ...($this->reportKey()->hasFacilityFilters() ? [
                'facilities' => ['nullable', 'string', 'max:500'],
                'statuses' => ['nullable', 'string', 'max:100'],
                'owner' => ['nullable', 'string', 'max:20'],
            ] : []),
            ...($groups === [] ? [] : ['group' => ['nullable', Rule::in(array_map(fn (ReportGroup $group): string => $group->value, $groups))]]),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $filters = $this->filters();
            $days = Date::parse($filters->from)->diffInDays(Date::parse($filters->to), false);
            $longest = $this->reportKey()->maxRangeDays($filters->group);

            if ($days < 0) {
                $validator->errors()->add('to', __('The end date must be on or after the start date.'));
            } elseif ($longest !== null && $days + 1 > $longest) {
                $validator->errors()->add('to', __('Pick at most :days days.', ['days' => $longest]));
            }
        }];
    }

    public function reportKey(): ReportKey
    {
        $report = $this->route('report');

        if ($report instanceof ReportKey) {
            return $report;
        }

        $slug = str_replace('reports.', '', (string) $this->route()->getName());
        $tabbed = TabbedReport::tryFrom($slug);

        if ($tabbed !== null) {
            $tab = $this->query('tab');

            return $tabbed->reportKey(is_string($tab) ? $tab : null);
        }

        return ReportKey::from($slug);
    }

    public function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }

    /**
     * The business date the page opens on: the open date, or today in the property time zone before go-live.
     */
    public function businessDate(): string
    {
        $property = $this->property();

        return (app(CurrentBusinessDate::class)->date($property) ?? app(PropertyToday::class)->date($property))->toDateString();
    }

    public function filters(): ReportFilters
    {
        if ($this->reportKey()->maxRangeDays() === null) {
            $date = $this->input('date');
            $date = is_string($date) && $date !== '' ? $date : $this->businessDate();

            return new ReportFilters(from: $date, to: $date, group: $this->group(), code: $this->code(), staff: $this->staff(), refundsOnly: $this->refundsOnly(), dateBasis: $this->dateBasis(), foreignOnly: $this->foreignOnly(), direction: $this->direction(), bucket: $this->bucket(), search: $this->search(), bothDirections: $this->bothDirections(), boatNotSet: $this->boatNotSet(), boatGroup: $this->boatGroup(), facilityIds: $this->facilityIds(), facilityStatuses: $this->facilityStatuses(), facilityKind: $this->facilityKind(), facilityBookingOwner: $this->facilityBookingOwner(), reservationList: $this->reservationList());
        }

        $from = $this->input('from');
        $to = $this->input('to');
        $from = is_string($from) && $from !== '' ? $from : null;
        $to = is_string($to) && $to !== '' ? $to : null;
        $default = $this->businessDate();
        $defaultFrom = Date::parse($default)->subDays($this->reportKey()->defaultDays() - 1)->toDateString();

        if ($this->reportKey()->opensOnMonth() && $from === null && $to === null) {
            $defaultFrom = Date::parse($default)->startOfMonth()->toDateString();
            $default = Date::parse($default)->endOfMonth()->toDateString();
        }

        $forwardDays = $this->reportKey()->opensForwardDays();

        if ($forwardDays !== null && $from === null && $to === null) {
            $defaultFrom = $default;
            $default = Date::parse($default)->addDays($forwardDays - 1)->toDateString();
        }

        return new ReportFilters(from: $from ?? $to ?? $defaultFrom, to: $to ?? $from ?? $default, group: $this->group(), code: $this->code(), staff: $this->staff(), refundsOnly: $this->refundsOnly(), dateBasis: $this->dateBasis(), foreignOnly: $this->foreignOnly(), direction: $this->direction(), bucket: $this->bucket(), search: $this->search(), bothDirections: $this->bothDirections(), boatNotSet: $this->boatNotSet(), boatGroup: $this->boatGroup(), facilityIds: $this->facilityIds(), facilityStatuses: $this->facilityStatuses(), facilityKind: $this->facilityKind(), facilityBookingOwner: $this->facilityBookingOwner(), reservationList: $this->reservationList());
    }

    /**
     * The tab, filters and sort of the reservations list, read like the list page, or null for every other report.
     */
    private function reservationList(): ?ReservationListFiltersData
    {
        return $this->reportKey() === ReportKey::Reservations
            ? app(ReservationDirectory::class)->filters($this->property(), $this)
            : null;
    }

    /**
     * The facility ids of Facility bookings: the whole numbers in the comma separated `facilities`, or none for every
     * facility. The report keeps only the property's own.
     *
     * @return list<int>
     */
    private function facilityIds(): array
    {
        if (! $this->reportKey()->hasFacilityFilters()) {
            return [];
        }

        return array_values(array_unique(array_map(intval(...), array_filter(
            explode(',', $this->string('facilities')->toString()),
            fn (string $id): bool => ctype_digit($id),
        ))));
    }

    /**
     * The booking statuses of Facility bookings: the `FacilityBookingStatus` values in the comma separated `statuses`,
     * in enum order, or none for the default (Tentative and Confirmed).
     *
     * @return list<string>
     */
    private function facilityStatuses(): array
    {
        if (! $this->reportKey()->hasFacilityFilters()) {
            return [];
        }

        $picked = explode(',', $this->string('statuses')->toString());

        return array_values(array_map(
            fn (FacilityBookingStatus $status): string => $status->value,
            array_filter(FacilityBookingStatus::cases(), fn (FacilityBookingStatus $status): bool => in_array($status->value, $picked, true)),
        ));
    }

    /**
     * The kind of Facility bookings, from its tab: `activities` or `facilities`, or null for All.
     */
    private function facilityKind(): ?FacilityKind
    {
        if (! $this->reportKey()->hasFacilityFilters()) {
            return null;
        }

        return FacilityBookingsTab::tryFrom($this->string('tab')->toString())?->kind();
    }

    /**
     * Whose bookings Facility bookings keeps, from `owner`: `room` (room reservations) or `event` (non-room
     * reservations), or null for both.
     */
    private function facilityBookingOwner(): ?FacilityBookingOwner
    {
        if (! $this->reportKey()->hasFacilityFilters()) {
            return null;
        }

        return FacilityBookingOwner::tryFrom($this->string('owner')->toString());
    }

    /**
     * The charge bucket of Daily report › Charges: the `bucket` in the URL, or null for every bucket.
     */
    private function bucket(): ?ChargeBucket
    {
        return $this->reportKey()->hasChargeFilters() ? ChargeBucket::tryFrom($this->string('bucket')->toString()) : null;
    }

    /**
     * The search text of a report with a search: the trimmed `search` in the URL, cut to 100 characters, or null when
     * it is empty.
     */
    private function search(): ?string
    {
        if (! $this->reportKey()->hasSearch()) {
            return null;
        }

        $search = mb_substr(trim($this->string('search')->toString()), 0, 100);

        return $search === '' ? null : $search;
    }

    /**
     * The direction of the Boat manifest: the `direction` in the URL. Null with `both`.
     * Other reports ignore it.
     */
    private function direction(): ?TransportDirection
    {
        if (! $this->reportKey()->hasDirectionFilter() || $this->bothDirections()) {
            return null;
        }

        return TransportDirection::tryFrom($this->string('direction')->toString()) ?? TransportDirection::In;
    }

    /**
     * The rows of the Boat manifest a Boat Trips tab keeps: `scheduled` (Boat in, Boat out), `other` (Others) or null (all).
     * Other reports ignore it.
     */
    private function boatGroup(): ?string
    {
        if (! $this->reportKey()->hasDirectionFilter()) {
            return null;
        }

        $group = $this->string('boat_group')->toString();

        return in_array($group, ['scheduled', 'other'], true) ? $group : null;
    }

    /**
     * Whether the Boat manifest shows Boat in and Boat out together: `direction=both`, or no direction (its default).
     */
    private function bothDirections(): bool
    {
        return $this->reportKey()->hasDirectionFilter() && TransportDirection::tryFrom($this->string('direction')->toString()) === null;
    }

    /**
     * The transaction code of a report that filters by one: the `code` in the URL, or null for every code.
     */
    private function code(): ?string
    {
        $code = $this->string('code')->toString();

        return $this->reportKey()->hasCodeFilter() && $code !== '' ? $code : null;
    }

    /**
     * The user id of the staff filter of Payments: the `staff` in the URL, or null for all staff.
     */
    private function staff(): ?int
    {
        return $this->reportKey()->hasPaymentFilters() && $this->filled('staff') ? $this->integer('staff') : null;
    }

    /**
     * The date basis of Payments: `dates` in the URL, or Posted.
     */
    private function dateBasis(): PaymentDateBasis
    {
        return $this->reportKey()->hasPaymentFilters() ? ($this->enum('dates', PaymentDateBasis::class) ?? PaymentDateBasis::Posted) : PaymentDateBasis::Posted;
    }

    private function refundsOnly(): bool
    {
        return $this->reportKey()->hasPaymentFilters() && $this->boolean('refunds');
    }

    private function foreignOnly(): bool
    {
        return $this->reportKey()->hasForeignFilter() && $this->boolean('foreign');
    }

    private function boatNotSet(): bool
    {
        return $this->reportKey()->hasBoatNotSetFilter() && $this->boolean('no_boat') && Transportation::allows($this->property(), TransportMode::Boat);
    }

    /**
     * The grouping of a report that takes one: the `group` in the URL, or the first group of the report.
     */
    private function group(): ?ReportGroup
    {
        $groups = $this->reportKey()->groups();

        return $groups === [] ? null : (ReportGroup::tryFrom($this->string('group')->toString()) ?? $groups[0]);
    }
}
