<?php

namespace App\Services\Packages;

use App\Models\BookedPricePart;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\ReservationUnit;
use App\Services\Rates\Pricing\NightPricePart;
use App\Services\Reservations\NightPricePlan;
use Brick\Money\Money;

/**
 * What Update price parts does to one package room or one tour of a reservation, or the refusal message. `unchanged`
 * says its parts are already those of the Pricing tab. The totals are what the guest pays, with tax.
 */
final readonly class PlannedPartsUpdate
{
    /**
     * @param  array<string, string>  $parts  The new parts: amount by name.
     * @param  array<int, list<NightPricePart>>  $nightParts  A room: the new parts by unit night id.
     * @param  list<NightPricePart>  $tourParts
     * @param  list<FolioLine>  $liveLines  A charged tour: its lines to reverse.
     */
    private function __construct(
        public string $label,
        public ?ReservationUnit $unit = null,
        public ?FacilityBooking $booking = null,
        public ?string $refusal = null,
        public bool $unchanged = false,
        public bool $charged = false,
        public array $parts = [],
        public ?Money $oldTotal = null,
        public ?Money $newTotal = null,
        public ?NightPricePlan $nightPlan = null,
        public array $nightParts = [],
        public array $tourParts = [],
        public array $liveLines = [],
        public ?Folio $folio = null,
        public ?string $businessDate = null,
    ) {}

    public static function refused(string $label, string $message): self
    {
        return new self($label, refusal: $message);
    }

    public static function unchanged(string $label): self
    {
        return new self($label, unchanged: true);
    }

    /**
     * @param  array<int, list<NightPricePart>>  $nightParts
     */
    public static function room(string $label, ReservationUnit $unit, NightPricePlan $plan, array $nightParts): self
    {
        $zero = Money::zero($unit->property->settings->currency->getCurrencyCode());
        $sum = fn (string $total): Money => array_reduce($plan->nights, fn (Money $carry, $night): Money => $carry->plus($night->{$total}), $zero);

        return new self(
            $label,
            unit: $unit,
            charged: $plan->businessDate !== null,
            parts: self::sums(array_merge(...array_values($nightParts))),
            oldTotal: $sum('oldTotal'),
            newTotal: $sum('newTotal'),
            nightPlan: $plan,
            nightParts: $nightParts,
        );
    }

    /**
     * @param  list<NightPricePart>  $tourParts
     * @param  list<FolioLine>  $liveLines
     */
    public static function tour(string $label, FacilityBooking $booking, array $tourParts, Money $oldTotal, Money $newTotal, array $liveLines, ?Folio $folio, ?string $businessDate): self
    {
        return new self(
            $label,
            booking: $booking,
            charged: $liveLines !== [],
            parts: self::sums($tourParts),
            oldTotal: $oldTotal,
            newTotal: $newTotal,
            tourParts: $tourParts,
            liveLines: $liveLines,
            folio: $folio,
            businessDate: $businessDate,
        );
    }

    public function changes(): bool
    {
        return $this->refusal === null && ! $this->unchanged;
    }

    /**
     * Whether booked parts are already the ones given.
     *
     * @param  iterable<BookedPricePart>  $booked
     * @param  list<NightPricePart>  $parts
     */
    public static function same(iterable $booked, array $parts): bool
    {
        $current = [];

        foreach ($booked as $part) {
            $current[] = [$part->charge_item_id, $part->name, $part->amount, $part->of_amount];
        }

        return $current === array_map(fn (NightPricePart $part): array => [$part->part->charge_item_id, $part->part->name, (string) $part->amount->getAmount(), (string) $part->of->getAmount()], $parts);
    }

    /**
     * @param  list<NightPricePart>  $parts
     * @return array<string, string>
     */
    private static function sums(array $parts): array
    {
        $sums = [];

        foreach ($parts as $part) {
            $sums[$part->part->name] = isset($sums[$part->part->name]) ? $sums[$part->part->name]->plus($part->amount) : $part->amount;
        }

        return array_map(fn (Money $sum): string => (string) $sum->getAmount(), $sums);
    }
}
