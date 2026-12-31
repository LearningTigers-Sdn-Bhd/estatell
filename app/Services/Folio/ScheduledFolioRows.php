<?php

namespace App\Services\Folio;

use App\Data\Folio\FolioRowData;
use App\Data\Shared\BadgeData;
use App\Enums\FacilityBookingStatus;
use App\Enums\FolioRowTag;
use App\Enums\FolioType;
use App\Enums\StayType;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Models\UnitNight;
use App\Services\Catalogues\BedTaxRates;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Catalogues\TaxWaivers;
use App\Services\Catalogues\UnknownNationalityTaxes;
use App\Services\Facilities\FacilityBookingCharge;
use App\Services\NightAudit\FirstBusinessDate;
use App\Services\Reservations\AddOnLabel;
use App\Services\Reservations\UnitNationality;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Works out what the night audit and the add-on posting will post, for the folio page. A night is Scheduled until its
 * `night:{unit_night_id}` line exists, and an add-on until its row has a `folio_line_id`. Nothing is stored and
 * nothing is written. Each block is a charge with its discount and tax children, placed on the folio the router
 * would choose (null while the unit has no folio). Tax is worked out with `TaxCalculator`, on the discounted amount.
 * A night before the go-live date is never charged, so it is never Scheduled (it keeps its quoted amount in `unit_nights`).
 * Each unit's lead guest drives its foreign-guest taxes, as `PostRoomCharges` and `PostCharge` do. While that
 * nationality is missing only the foreign-guest taxes are left out (`UnknownNationalityTaxes`), and each block names them in
 * `taxesLeftOut`; the posting itself still refuses. Expects the property's `settings` and
 * the reservation's `booker` to be loaded. See docs/13-folio/05-folio-page.md.
 */
class ScheduledFolioRows
{
    /** @var Collection<int, Tax>|null The property's taxes with the ids of their codes, read once for all rows. */
    private ?Collection $propertyTaxes = null;

    public function __construct(
        private FolioRouter $folioRouter,
        private TaxCalculator $taxCalculator,
        private NightChargeQuote $nightChargeQuote,
        private DayUseChargeQuote $dayUseChargeQuote,
        private FirstBusinessDate $firstBusinessDate,
        private CollectedTaxPayer $collectedTaxPayer,
        private UnitNationality $unitNationality,
        private FacilityBookingCharge $facilityBookingCharge,
        private TaxWaivers $taxWaivers,
        private BedTaxRates $bedTaxRates,
        private UnknownNationalityTaxes $unknownNationalityTaxes,
    ) {}

    /**
     * Each block also carries its transaction `code`, so the Move charges preview can route it again with proposed rules.
     * The collected taxes the guest pays (`CollectedTaxPayer`) are a block of their own on the unit folio, marked
     * `guestTax`: they stay with the guest, so Move charges never routes them. Such a block also carries its room
     * charge row (`parentRow`) and that charge's folio (`parentTarget`), so the folio tab can show the charge above them.
     *
     * An add-on block carries its `quantity`; without one it is 1.
     *
     * @param  array<int, string>  $unitLabels  Short unit label (room, or room type) by unit id.
     * @return list<array{target: int|null, unit: int, date: string, code: TransactionCode, follows?: TransactionCode|null, rows: list<FolioRowData>, taxesLeftOut: list<string>, quantity?: int, guestTax?: true, parentRow?: FolioRowData, parentTarget?: int}>
     */
    public function forReservation(Property $property, Reservation $reservation, array $unitLabels): array
    {
        $currency = $property->settings?->currency->getCurrencyCode();
        $codes = TransactionCode::query()
            ->where('property_id', $property->id)
            ->whereIn('system_key', [SystemTransactionCode::RoomRevenue->value, SystemTransactionCode::DayUseRevenue->value])
            ->get()
            ->keyBy('system_key');
        $roomCode = $codes->get(SystemTransactionCode::RoomRevenue->value);
        $dayUseCode = $codes->get(SystemTransactionCode::DayUseRevenue->value);

        if ($currency === null || ($roomCode === null && $dayUseCode === null)) {
            return [];
        }

        $this->propertyTaxes = null;
        $units = $reservation->units()
            ->whereIn('status', array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->with(['discount', 'taxWaivers', 'nights' => fn ($nights) => $nights->orderBy('date'), 'nights.ratePlan.inclusions.chargeItem.transactionCode', 'nights.priceParts.chargeItem.transactionCode', 'addOns' => fn ($addOns) => $addOns->whereNull('folio_line_id'), 'addOns.chargeItem.transactionCode', 'addOns.ageGroup', 'addOns.legLinks.unitTransportLeg'])
            ->orderBy('id')
            ->get();
        $dayUseUnits = $units->filter(fn (ReservationUnit $unit): bool => $unit->stay_type === StayType::DayUse)->load('dayUse', 'ratePlan.inclusions.chargeItem.transactionCode');
        $posted = FolioLine::query()
            ->whereIn('idempotency_key', [
                ...$units->flatMap(fn (ReservationUnit $unit): Collection => $unit->nights->map(fn (UnitNight $night): string => 'night:'.$night->id))->all(),
                ...$dayUseUnits->map(fn (ReservationUnit $unit): string => 'dayuse:'.$unit->id)->all(),
            ])
            ->pluck('idempotency_key')
            ->flip();
        $resolve = $this->folioRouter->resolverFor($reservation);
        $guestTaxIds = $this->collectedTaxPayer->resolverFor($reservation);
        /** @var array<int, int>|null $unitFolioIds */
        $unitFolioIds = null;
        $nationalities = $this->unitNationality->forUnits($units);
        $goLive = $this->firstBusinessDate->date($property)?->toDateString();
        $blocks = [];

        foreach ($units as $unit) {
            $label = $unitLabels[$unit->id] ?? null;
            $first = true;
            $nationality = $nationalities[$unit->id] ?? null;
            $this->propertyTaxes ??= $this->nightChargeQuote->propertyTaxes($property);
            $knownTaxes = $this->unknownNationalityTaxes->known($this->propertyTaxes, $nationality);
            $unitTaxes = $this->bedTaxRates->for($this->taxWaivers->without($this->propertyTaxes, $unit), $unit);

            if ($unit->stay_type === StayType::DayUse && $unit->dayUse !== null && $dayUseCode !== null && ! $posted->has('dayuse:'.$unit->id)) {
                $quote = $this->dayUseChargeQuote->quote($property, $knownTaxes, $unit, $unit->dayUse, $dayUseCode, $nationality);

                foreach ($quote->isRefused() ? [] : $quote->charges as $charge) {
                    $blocks[] = [
                        'target' => $resolve($unit, $charge->code, $charge->follows),
                        'unit' => $unit->id,
                        'date' => $unit->dayUse->date->toDateString(),
                        'code' => $charge->code,
                        'follows' => $charge->follows,
                        'rows' => $this->chargeRows($charge, $unit->dayUse->date->toDateString(), false, $label),
                        'taxesLeftOut' => $this->unknownNationalityTaxes->leftOut($unitTaxes, $charge->code, $nationality),
                    ];
                }
            }

            foreach ($roomCode === null ? [] : $unit->nights as $night) {
                $isFirst = $first;
                $first = false;

                if ($posted->has('night:'.$night->id) || ($goLive !== null && $night->date->toDateString() < $goLive)) {
                    continue;
                }

                $quote = $this->nightChargeQuote->quote($property, $knownTaxes, $unit, $night, $isFirst, $roomCode, $nationality);

                if ($quote->isRefused()) {
                    continue;
                }

                foreach ($quote->charges as $index => $charge) {
                    $target = $resolve($unit, $charge->code, $charge->follows);
                    $rows = $this->chargeRows($charge, $night->date->toDateString(), $charge->key === 'night:'.$night->id && $night->override_amount !== null, $label);
                    $guestKeys = array_map(fn (int $taxId): string => $charge->key.':tax:'.$taxId, $index === 0 ? $guestTaxIds($unit, $target) : []);
                    $blocks[] = [
                        'target' => $target,
                        'unit' => $unit->id,
                        'date' => $night->date->toDateString(),
                        'code' => $charge->code,
                        'follows' => $charge->follows,
                        'rows' => array_values(array_filter($rows, fn (FolioRowData $row): bool => ! in_array($row->key, $guestKeys, true))),
                        'taxesLeftOut' => $this->unknownNationalityTaxes->leftOut($unitTaxes, $charge->code, $nationality),
                    ];
                    $guestRows = array_values(array_filter($rows, fn (FolioRowData $row): bool => in_array($row->key, $guestKeys, true)));

                    if ($guestRows !== []) {
                        $blocks[] = [
                            'target' => ($unitFolioIds ??= $this->unitFolioIds($reservation))[$unit->id] ?? null,
                            'unit' => $unit->id,
                            'date' => $night->date->toDateString(),
                            'code' => $charge->code,
                            'rows' => $guestRows,
                            'taxesLeftOut' => [],
                            'guestTax' => true,
                            'parentRow' => $rows[0],
                            'parentTarget' => $target,
                        ];
                    }
                }
            }

            foreach ($unit->addOns as $addOn) {
                $code = $addOn->chargeItem->transactionCode;
                $date = ($addOn->service_date ?? $unit->arrival_date)->toDateString();

                $blocks[] = [
                    'target' => $resolve($unit, $code),
                    'unit' => $unit->id,
                    'date' => $date,
                    'code' => $code,
                    'rows' => $this->addOnRows($property, $addOn, $code, $date, $currency, $nationality, $label),
                    'taxesLeftOut' => $this->unknownNationalityTaxes->leftOut($this->propertyTaxes, $code, $nationality),
                    'quantity' => $addOn->quantity,
                ];
            }
        }

        usort($blocks, fn (array $a, array $b): int => [$a['date'], $a['unit']] <=> [$b['date'], $b['unit']]);

        return $blocks;
    }

    /**
     * The facility bookings of the given folios that the night audit will post: Tentative or Confirmed, with a price and
     * no `facility:{id}` line yet. One block each, on the booking's folio (Charge to is chosen, never routed), with no
     * unit (`unit` 0). A booking charged by hand shows nothing. The amounts come from `FacilityBookingCharge`, the same
     * as `PostFacilityBooking`. See docs/33-facilities/04-facility-bookings.md#posting.
     *
     * @param  list<int>  $folioIds
     * @return list<array{target: int, unit: int, date: string, code: TransactionCode, rows: list<FolioRowData>, taxesLeftOut: list<string>, quantity: int}>
     */
    public function forFacilityBookings(Property $property, array $folioIds): array
    {
        if ($folioIds === [] || $property->settings === null) {
            return [];
        }

        $bookings = FacilityBooking::query()
            ->where('property_id', $property->id)
            ->whereIn('folio_id', $folioIds)
            ->whereIn('status', [FacilityBookingStatus::Tentative->value, FacilityBookingStatus::Confirmed->value])
            ->whereNotNull('unit_amount')
            ->whereNotExists(fn ($lines) => $lines->selectRaw('1')
                ->from('folio_lines')
                ->whereRaw("folio_lines.idempotency_key = 'facility:' || facility_bookings.id"))
            ->with(FacilityBookingCharge::relations())
            ->ordered()
            ->get();
        $blocks = [];

        foreach ($bookings as $booking) {
            $charge = $this->facilityBookingCharge->forDisplay($property, $booking);

            if ($charge === null) {
                continue;
            }

            $key = 'facility:'.$booking->id;
            $date = $booking->booking_date->toDateString();
            $tax = $charge['tax'];
            $amount = $tax->isCalculated() ? $tax->netAmount : $charge['unitAmount']->multipliedBy($charge['quantity']);
            $blocks[] = [
                'target' => $booking->folio_id,
                'unit' => 0,
                'date' => $date,
                'code' => $charge['code'],
                'rows' => [
                    $this->row($key, $date, $charge['description'].($charge['quantity'] > 1 ? ' ×'.$charge['quantity'] : ''), 0, null, $amount, [FolioRowTag::Scheduled]),
                    ...$this->taxRows($key, $date, null, $tax),
                ],
                'taxesLeftOut' => $charge['taxesLeftOut'],
                'quantity' => $charge['quantity'],
            ];

            foreach ($charge['parts'] as $part) {
                $blocks[] = [
                    'target' => $booking->folio_id,
                    'unit' => 0,
                    'date' => $date,
                    'code' => $part['code'],
                    'rows' => [
                        $this->row($part['key'], $date, $part['description'], 0, null, $part['tax']->netAmount ?? $part['amount'], [FolioRowTag::Scheduled]),
                        ...$this->taxRows($part['key'], $date, null, $part['tax']),
                    ],
                    'taxesLeftOut' => $part['taxesLeftOut'],
                    'quantity' => 1,
                ];
            }
        }

        return $blocks;
    }

    /**
     * @return array<int, int> The unit folio id by unit id.
     */
    private function unitFolioIds(Reservation $reservation): array
    {
        return Folio::query()
            ->where('reservation_id', $reservation->id)
            ->where('type', FolioType::Unit)
            ->oldest('id')
            ->pluck('id', 'reservation_unit_id')
            ->all();
    }

    /**
     * The charge, its discounts, then its tax. Each charge is its own block, because routing is by transaction code.
     *
     * @return list<FolioRowData>
     */
    public function chargeRows(QuotedCharge $charge, string $date, bool $overridden, ?string $label): array
    {
        $rows = [$this->row($charge->key, $date, $charge->description, 0, $label, $charge->lineAmount, $overridden ? [FolioRowTag::Scheduled, FolioRowTag::Overridden] : [FolioRowTag::Scheduled])];

        foreach ($charge->discounts as $discount) {
            $rows[] = $this->row($discount->key, $date, $discount->description, 1, $label, $discount->amount->negated(), [FolioRowTag::Scheduled]);
        }

        return [...$rows, ...$this->taxRows($charge->key, $date, $label, $charge->tax)];
    }

    /**
     * @return list<FolioRowData>
     */
    public function addOnRows(Property $property, UnitAddOn $addOn, TransactionCode $code, string $date, string $currency, ?string $nationality, ?string $label): array
    {
        $key = 'addon:'.$addOn->id;
        $entered = Money::of($addOn->unit_amount, $currency)->multipliedBy($addOn->quantity);
        $tax = $this->tax($property, $code, $entered, (string) $addOn->quantity, $nationality);
        $name = AddOnLabel::for($addOn).($addOn->quantity > 1 ? ' ×'.$addOn->quantity : '');

        return [
            $this->row($key, $date, $name, 0, $label, $tax->isCalculated() ? $tax->netAmount : $entered, [FolioRowTag::Scheduled]),
            ...$this->taxRows($key, $date, $label, $tax),
        ];
    }

    private function tax(Property $property, TransactionCode $code, Money $entered, string $quantity, ?string $nationality): TaxCalculationResult
    {
        $this->propertyTaxes ??= $this->nightChargeQuote->propertyTaxes($property);
        $taxes = $this->unknownNationalityTaxes->known($this->propertyTaxes, $nationality)->filter(fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $code->id));

        return $this->taxCalculator->calculateWithTaxes($property, $taxes, $entered, $quantity, $nationality);
    }

    /**
     * A refused tax (an inclusive flat tax above the amount) shows no tax rows.
     *
     * @return list<FolioRowData>
     */
    private function taxRows(string $key, string $date, ?string $label, TaxCalculationResult $tax): array
    {
        return array_map(
            fn ($component): FolioRowData => $this->row($key.':tax:'.$component->taxId, $date, $component->name, 1, $label, $component->amount, [FolioRowTag::Scheduled]),
            $tax->isCalculated() ? $tax->taxes : [],
        );
    }

    /**
     * @param  list<FolioRowTag>  $tags
     */
    private function row(string $key, string $date, string $description, int $level, ?string $unit, Money $amount, array $tags): FolioRowData
    {
        $kind = match (true) {
            str_contains($key, ':tax:') => TransactionKind::Tax,
            str_ends_with($key, ':discount'), str_ends_with($key, ':stay-discount') => TransactionKind::Adjustment,
            default => TransactionKind::Charge,
        };

        return new FolioRowData($key, 'scheduled', $date, $description, $level, $unit, (string) $amount->getAmount(), array_map(BadgeData::fromFolioRowTag(...), $tags), kind: $kind);
    }
}
