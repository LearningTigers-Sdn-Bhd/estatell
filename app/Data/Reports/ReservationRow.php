<?php

namespace App\Data\Reports;

use App\Data\Reservations\ReservationGroupData;
use App\Enums\RemarkKind;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Services\Meals\MealPlanLabel;
use App\Services\Reservations\ReservationGroups;
use App\Services\Reservations\StayLabel;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of the Reservations report: one reservation of the reservations list. The property names are the column keys
 * of `ReportKey::Reservations`. `key` is the reservation id. Dates, units, rooms and the meal plan come from the units
 * that hold inventory, or from every unit when none does, like the list. The money comes from `ReservationMoney`.
 *
 * In group mode a row also has its `property` and `currency` (`inGroup()`).
 *
 * Grouped, `group` is the label of the row's group and `group_title` its export heading with the counts. Grouped by a room field, a row is one room (a unit): `key` is the
 * list's row key and the dates, room, status and meal plan are the unit's. The money shows on the first room of a
 * booking only; its other rooms have `billed_to`, the reference, in Balance and no other money.
 * See docs/12-reservations/18-list-views.md#phase-2-fields-and-export and #phase-4-group-by.
 */
class ReservationRow extends Data implements ReportRow
{
    public function __construct(
        public int|string $key,
        public string $reference,
        public string $booker,
        public ?string $arrival,
        public ?string $departure,
        public int $nights,
        public ?string $stay_label,
        public string $units,
        public string $rooms,
        public string $source,
        public string $status,
        public string $total,
        public string $paid,
        public string $billed,
        public string $balance,
        public ?string $market_segment,
        public ?string $sales_person,
        public ?string $company,
        public ?string $meal_plan,
        public ?string $housekeeping_remarks,
        public ?string $dietary_remarks,
        public ?string $package_remarks,
        public ?string $payment_remarks,
        public ?string $group = null,
        public ?string $group_title = null,
        public ?string $billed_to = null,
        public ?int $property_id = null,
        public ?string $property = null,
        public ?string $currency = null,
    ) {}

    /**
     * The row in Group › Reservations: with its property's name and currency code. Where the role does not show
     * guests, the booker is left empty, like the list.
     */
    public function inGroup(string $property, ?string $currency, bool $showsGuests): self
    {
        $row = clone $this;
        $row->property = $property;
        $row->currency = $currency;
        $row->booker = $showsGuests ? $this->booker : '';

        return $row;
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        if ($this->billed_to !== null) {
            return [...$this->texts(), 'stay' => $this->stayCell(), ...$this->billedToMoney()];
        }

        return [
            ...$this->texts(),
            'stay' => $this->stayCell(),
            'total' => number_format((float) $this->total, 2),
            'paid' => number_format((float) $this->paid, 2),
            'billed' => number_format((float) $this->billed, 2),
            'balance' => number_format((float) $this->balance, 2),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        if ($this->billed_to !== null) {
            return [...$this->texts(), 'stay' => $this->arrival === null ? '' : "{$this->arrival} – {$this->departure}", ...$this->billedToMoney()];
        }

        return [
            ...$this->texts(),
            'stay' => $this->arrival === null ? '' : "{$this->arrival} – {$this->departure}",
            'total' => round((float) $this->total, 2),
            'paid' => round((float) $this->paid, 2),
            'billed' => round((float) $this->billed, 2),
            'balance' => round((float) $this->balance, 2),
        ];
    }

    /**
     * Expects the list query of `ReservationDirectory`, with its relations.
     *
     * @param  array<int, string>  $assigned  The room number or bed label of the first night, by unit id.
     * @param  ReservationUnit|null  $unit  The unit of a room row, or null for a row of the whole reservation.
     * @param  ReservationGroupData|null  $group  The row's group, or null when the list is not grouped.
     */
    public static function fromModel(Reservation $reservation, array $assigned, ?ReservationUnit $unit = null, ?ReservationGroupData $group = null): self
    {
        $liveUnits = (int) $reservation->getAttribute('live_units');
        $counted = $unit !== null
            ? $reservation->units->where('id', $unit->id)
            : $reservation->units->filter(fn (ReservationUnit $one): bool => $liveUnits === 0 || $one->status->holdsInventory());
        $arrival = $unit?->arrival_date->toDateString() ?? $reservation->getAttribute('first_arrival');
        $departure = $unit?->departure_date->toDateString() ?? $reservation->getAttribute('last_departure');
        $mealPlans = app(MealPlanLabel::class);
        $remark = fn (RemarkKind $kind): ?string => $reservation->remarks
            ->first(fn (ReservationRemark $remark): bool => $remark->kind === $kind && $remark->body !== '')?->body;

        return new self(
            key: $unit === null ? $reservation->id : app(ReservationGroups::class)->rowKey($reservation),
            reference: $reservation->reference,
            booker: $reservation->booker->full_name,
            arrival: $arrival,
            departure: $departure,
            nights: $arrival === null ? 0 : (int) CarbonImmutable::parse($arrival)->diffInDays(CarbonImmutable::parse($departure)),
            stay_label: app(StayLabel::class)->forUnits($counted),
            units: $unit !== null ? (string) $reservation->getAttribute('row_room_type') : $counted->countBy(fn (ReservationUnit $unit): string => $unit->roomType->name)
                ->map(fn (int $count, string $name): string => __(':count× :name', ['count' => $count, 'name' => $name]))
                ->implode(', '),
            rooms: $unit !== null ? (string) $reservation->getAttribute('row_assigned') : $counted->map(fn (ReservationUnit $one): ?string => $assigned[$one->id] ?? null)->filter()->implode(', '),
            source: $reservation->bookingSource->name,
            status: $unit?->status->label() ?? $reservation->status->label(),
            total: BigDecimal::of((string) $reservation->getAttribute('stay_total'))->toScale(2)->__toString(),
            paid: (string) $reservation->getAttribute('paid'),
            billed: (string) $reservation->getAttribute('billed'),
            balance: (string) $reservation->getAttribute('balance'),
            market_segment: $reservation->marketSegment?->name,
            sales_person: $reservation->salesPerson?->name,
            company: $reservation->company?->name,
            meal_plan: $counted->map(fn (ReservationUnit $unit): ?string => $mealPlans->forRatePlan($unit->ratePlan))->filter()->unique()->implode('; ') ?: null,
            housekeeping_remarks: $remark(RemarkKind::Housekeeping),
            dietary_remarks: $remark(RemarkKind::Dietary),
            package_remarks: $remark(RemarkKind::Package),
            payment_remarks: $remark(RemarkKind::Payment),
            group: $group?->label,
            group_title: $group?->title(),
            billed_to: $unit === null || $reservation->getAttribute('is_first_row') ? null : $reservation->reference,
            property_id: $reservation->property_id,
        );
    }

    /**
     * The text columns, the same in the PDF and the spreadsheet.
     *
     * @return array<string, string>
     */
    private function texts(): array
    {
        return [
            'group' => $this->group ?? '',
            'property' => $this->property ?? '',
            'currency' => $this->currency ?? '',
            'reference' => $this->reference,
            'booker' => $this->booker,
            'units' => $this->units,
            'rooms' => $this->rooms,
            'source' => $this->source,
            'status' => $this->status,
            'market_segment' => $this->market_segment ?? '',
            'sales_person' => $this->sales_person ?? '',
            'company' => $this->company ?? '',
            'meal_plan' => $this->meal_plan ?? '',
            'housekeeping_remarks' => $this->housekeeping_remarks ?? '',
            'dietary_remarks' => $this->dietary_remarks ?? '',
            'package_remarks' => $this->package_remarks ?? '',
            'payment_remarks' => $this->payment_remarks ?? '',
        ];
    }

    private function stayCell(): string
    {
        return $this->arrival === null ? '' : CarbonImmutable::parse($this->arrival)->format('j M Y').' – '.CarbonImmutable::parse($this->departure)->format('j M Y').' ('.$this->length().')';
    }

    /**
     * The money cells of a booking's other room: "Billed to {reference}" in Balance, the rest empty, so one balance never
     * reads as several.
     *
     * @return array<string, string>
     */
    private function billedToMoney(): array
    {
        return ['total' => '', 'paid' => '', 'billed' => '', 'balance' => __('Billed to :reference', ['reference' => $this->billed_to])];
    }

    /**
     * The length of the stay: the day-use label, or the number of nights.
     */
    private function length(): string
    {
        return $this->stay_label ?? trans_choice(':count night|:count nights', $this->nights, ['count' => $this->nights]);
    }
}
