<?php

namespace App\Services\Facilities;

use App\Models\FacilityBooking;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\TransactionCode;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Catalogues\UnknownNationalityTaxes;
use App\Services\Packages\BookedPriceSplit;
use Brick\Money\Money;

/**
 * What one facility booking charges: the facility's transaction code, the unit price, how many units of it the rate
 * basis gives, the tax, and the line description "{facility} · {from}–{to}". `PostFacilityBooking` posts it and
 * `ScheduledFolioRows` shows it, so the two agree, but while the
 * nationality is missing the post is refused and the Scheduled row only leaves out the foreign-guest taxes. Taxes use the nationality of the folio's payer guest, else
 * the event's payer, else the reservation's booker, as the Book facility quote does. Null for a booking charged by
 * hand (no price). A tour with price parts charges the hotel's own part on the facility's code and each part on its own
 * item, with that item's taxes (`parts`, keys `facility:{id}:part:{part id}`). See docs/33-facilities/04-facility-bookings.md#posting.
 */
class FacilityBookingCharge
{
    public function __construct(private TaxCalculator $taxCalculator, private UnknownNationalityTaxes $unknownNationalityTaxes, private BookedPriceSplit $bookedPriceSplit) {}

    /**
     * The charge to post. Expects `facility.chargeItem.transactionCode`, `folio.payerGuest`, `event.payerGuest` and `reservation.booker`
     * to be loaded, and the property's `settings`.
     *
     * @return array{code: TransactionCode, description: string, quantity: int, unitAmount: Money, tax: TaxCalculationResult, parts: list<array{key: string, code: TransactionCode, description: string, amount: Money, tax: TaxCalculationResult}>}|null
     */
    public function for(Property $property, FacilityBooking $booking): ?array
    {
        $charge = $this->charge($property, $booking);

        if ($charge === null) {
            return null;
        }

        ['nationality' => $nationality] = $charge;
        unset($charge['nationality']);

        return [
            ...$charge,
            'tax' => $this->taxCalculator->calculate($property, $charge['code'], $charge['unitAmount']->multipliedBy($charge['quantity']), (string) $charge['quantity'], $nationality),
            'parts' => array_map(fn (array $part): array => [...$part, 'tax' => $this->taxCalculator->calculate($property, $part['code'], $part['amount'], '1', $nationality)], $charge['parts']),
        ];
    }

    /**
     * The charge to show before it is posted: a missing nationality leaves out only the foreign-guest taxes, named in
     * `taxesLeftOut`. Expects the same relations as `for()`.
     *
     * @return array{code: TransactionCode, description: string, quantity: int, unitAmount: Money, tax: TaxCalculationResult, taxesLeftOut: list<string>, parts: list<array{key: string, code: TransactionCode, description: string, amount: Money, tax: TaxCalculationResult, taxesLeftOut: list<string>}>}|null
     */
    public function forDisplay(Property $property, FacilityBooking $booking): ?array
    {
        $charge = $this->charge($property, $booking);

        if ($charge === null) {
            return null;
        }

        ['nationality' => $nationality, 'code' => $code] = $charge;
        unset($charge['nationality']);
        $shown = function (TransactionCode $code, Money $amount, int $quantity) use ($property, $nationality): array {
            $taxes = $property->taxes()
                ->whereHas('applicableTransactionCodes', fn ($query) => $query->whereKey($code->id))
                ->with('applicableTransactionCodes:id')
                ->get();

            return [
                'tax' => $this->taxCalculator->calculateWithTaxes($property, $this->unknownNationalityTaxes->known($taxes, $nationality), $amount, (string) $quantity, $nationality),
                'taxesLeftOut' => $this->unknownNationalityTaxes->leftOut($taxes, $code, $nationality),
            ];
        };

        return [
            ...$charge,
            ...$shown($code, $charge['unitAmount']->multipliedBy($charge['quantity']), $charge['quantity']),
            'parts' => array_map(fn (array $part): array => [...$part, ...$shown($part['code'], $part['amount'], 1)], $charge['parts']),
        ];
    }

    /**
     * @return array{code: TransactionCode, description: string, quantity: int, unitAmount: Money, nationality: string|null, parts: list<array{key: string, code: TransactionCode, description: string, amount: Money}>}|null
     */
    private function charge(Property $property, FacilityBooking $booking): ?array
    {
        if ($booking->unit_amount === null) {
            return null;
        }

        $facility = $booking->facility;
        $code = $facility->chargeItem->transactionCode;
        // A tour's price is for its whole party, charged once.
        $quantity = $booking->tour_rate_plan_id !== null ? 1 : $facility->rate_basis->quantity($booking->starts_at, $booking->ends_at, $booking->quantity, $facility->booked_by, $booking->private);
        $unitAmount = Money::of($booking->unit_amount, $property->settings->currency->getCurrencyCode());
        ['own' => $unitAmount, 'parts' => $parts] = $this->bookedPriceSplit->of($unitAmount, $booking->priceParts);
        $nationality = $booking->folio->payerGuest->nationality_code
            ?? $booking->event->payerGuest->nationality_code
            ?? $booking->reservation?->booker?->nationality_code;

        return [
            'code' => $code,
            'description' => self::description($booking),
            'quantity' => $quantity,
            'unitAmount' => $unitAmount,
            'nationality' => $nationality,
            'parts' => array_map(fn (array $line): array => [
                'key' => 'facility:'.$booking->id.':part:'.$line['part']->id,
                'code' => $line['part']->chargeItem->transactionCode,
                'description' => $line['part']->name.' · '.$booking->tourRatePlan?->name,
                'amount' => $line['amount'],
            ], $parts),
        ];
    }

    /**
     * The relations `for()` needs, for `with()` or `load()`.
     *
     * @return list<string>
     */
    public static function relations(): array
    {
        return ['facility.chargeItem.transactionCode', 'folio.payerGuest', 'event.payerGuest', 'reservation.booker', 'tourRatePlan', 'priceParts.chargeItem.transactionCode'];
    }

    /**
     * The ids of the given bookings that have a posted `facility:{id}` line.
     *
     * @param  iterable<FacilityBooking>  $bookings
     * @return array<int, true> keyed by booking id
     */
    public function postedIds(iterable $bookings): array
    {
        $keys = [];

        foreach ($bookings as $booking) {
            $keys[] = 'facility:'.$booking->id;
        }

        if ($keys === []) {
            return [];
        }

        $posted = [];

        foreach (FolioLine::query()->whereIn('idempotency_key', $keys)->pluck('idempotency_key') as $key) {
            $posted[(int) substr((string) $key, 9)] = true;
        }

        return $posted;
    }

    public static function description(FacilityBooking $booking): string
    {
        $times = substr($booking->starts_at, 0, 5).'–'.substr($booking->ends_at, 0, 5);

        if ($booking->tour_rate_plan_id === null) {
            return $booking->facility->name.' · '.$times;
        }

        $party = trans_choice(':count adult|:count adults', (int) $booking->tour_adults).($booking->children > 0 ? ', '.trans_choice(':count child|:count children', $booking->children) : '');

        return $booking->tourRatePlan->name.' · '.$times.' · '.$party;
    }
}
