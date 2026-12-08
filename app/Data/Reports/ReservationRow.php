<?php

namespace App\Data\Reports;

use App\Enums\RemarkKind;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Services\Meals\MealPlanLabel;
use App\Services\Reservations\StayLabel;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of the Reservations report: one reservation of the reservations list. The property names are the column keys
 * of `ReportKey::Reservations`. `key` is the reservation id. Dates, units, rooms and the meal plan come from the units
 * that hold inventory, or from every unit when none does, like the list. The money comes from `ReservationMoney`.
 * See docs/12-reservations/18-list-views.md#phase-2-fields-and-export.
 */
class ReservationRow extends Data implements ReportRow
{
    public function __construct(
        public int $key,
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
    ) {}

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            ...$this->texts(),
            'stay' => $this->arrival === null ? '' : CarbonImmutable::parse($this->arrival)->format('j M Y').' – '.CarbonImmutable::parse($this->departure)->format('j M Y').' ('.$this->length().')',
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
     * Expects the list query of `ReservationDirectory` and the `remarks`, `company`, `salesPerson`, `marketSegment` and
     * `units.ratePlan.inclusions.mealPeriod` relations.
     *
     * @param  array<int, string>  $assigned  The room number or bed label of the first night, by unit id.
     */
    public static function fromModel(Reservation $reservation, array $assigned): self
    {
        $liveUnits = (int) $reservation->getAttribute('live_units');
        $counted = $reservation->units->filter(fn (ReservationUnit $unit): bool => $liveUnits === 0 || $unit->status->holdsInventory());
        $arrival = $reservation->getAttribute('first_arrival');
        $departure = $reservation->getAttribute('last_departure');
        $mealPlans = app(MealPlanLabel::class);
        $remark = fn (RemarkKind $kind): ?string => $reservation->remarks
            ->first(fn (ReservationRemark $remark): bool => $remark->kind === $kind && $remark->body !== '')?->body;

        return new self(
            key: $reservation->id,
            reference: $reservation->reference,
            booker: $reservation->booker->full_name,
            arrival: $arrival,
            departure: $departure,
            nights: $arrival === null ? 0 : (int) CarbonImmutable::parse($arrival)->diffInDays(CarbonImmutable::parse($departure)),
            stay_label: app(StayLabel::class)->forUnits($counted),
            units: $counted->countBy(fn (ReservationUnit $unit): string => $unit->roomType->name)
                ->map(fn (int $count, string $name): string => __(':count× :name', ['count' => $count, 'name' => $name]))
                ->implode(', '),
            rooms: $counted->map(fn (ReservationUnit $unit): ?string => $assigned[$unit->id] ?? null)->filter()->implode(', '),
            source: $reservation->bookingSource->name,
            status: $reservation->status->label(),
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

    /**
     * The length of the stay: the day-use label, or the number of nights.
     */
    private function length(): string
    {
        return $this->stay_label ?? trans_choice(':count night|:count nights', $this->nights, ['count' => $this->nights]);
    }
}
