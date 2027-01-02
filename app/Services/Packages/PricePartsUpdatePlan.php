<?php

namespace App\Services\Packages;

use App\Enums\FacilityBookingStatus;
use App\Enums\FolioStatus;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\FacilityBooking;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\RatePlanPart;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitNight;
use App\Services\Facilities\FacilityBookingCharge;
use App\Services\Folio\FolioPostability;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Rates\Pricing\NightPricePart;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\StayPricePart;
use App\Services\Reservations\NightPriceChangePreview;
use App\Services\Reservations\ReservationRefusals;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * What Update price parts would do to a reservation: each package room and each tour takes the parts its package has on
 * the Pricing tab now. The price before tax stays; only its split, and so its tax, changes. Reads only.
 * See docs/09-packages/06-price-parts.md#update-price-parts.
 */
class PricePartsUpdatePlan
{
    private const array UNIT_STATUSES = [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut];

    public function __construct(
        private PackagePartyPrice $packagePartyPrice,
        private PackagePriceQuote $packagePriceQuote,
        private PackagePriceParts $packagePriceParts,
        private BookedPriceSplit $bookedPriceSplit,
        private NightPriceChangePreview $nightPriceChangePreview,
        private FacilityBookingCharge $facilityBookingCharge,
        private FolioPostability $folioPostability,
        private CurrentBusinessDate $currentBusinessDate,
        private ReservationRefusals $refusals,
    ) {}

    /**
     * Whether the reservation has a package with price parts, now or when it was booked.
     */
    public function isOffered(Reservation $reservation): bool
    {
        $hasParts = fn ($query) => $query->whereHas('parts')->orWhereHas('parent.parts');

        return $this->unitQuery($reservation)
            ->where(fn ($units) => $units->whereHas('ratePlan', fn ($plan) => $plan->where($hasParts))->orWhereHas('nights.priceParts'))->exists()
            || $this->tourQuery($reservation)
                ->where(fn ($tours) => $tours->whereHas('tourRatePlan', fn ($plan) => $plan->where($hasParts))->orWhereHas('priceParts'))->exists();
    }

    /**
     * @return list<PlannedPartsUpdate>
     */
    public function for(Property $property, Reservation $reservation): array
    {
        $units = $this->unitQuery($reservation)->with(['ratePlan', 'roomType', 'childAges'])->orderBy('id')->get();
        $tours = $this->tourQuery($reservation)->with(FacilityBookingCharge::relations())->orderBy('booking_date')->orderBy('id')->get();

        return [
            ...$units->map(fn (ReservationUnit $unit): PlannedPartsUpdate => $this->unit($unit->setRelation('property', $property), $units->where('rate_plan_id', $unit->rate_plan_id)))->all(),
            ...$tours->map(fn (FacilityBooking $booking): PlannedPartsUpdate => $this->tour($property, $booking))->all(),
        ];
    }

    /**
     * @param  non-empty-list<PlannedPartsUpdate>  $updates  The ones that change.
     */
    public static function difference(array $updates): Money
    {
        return Money::sum(...array_map(fn (PlannedPartsUpdate $update): Money => $update->newTotal->minus($update->oldTotal), $updates));
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units  The reservation's units on the same package: they share its pax tier.
     */
    private function unit(ReservationUnit $unit, Collection $units): PlannedPartsUpdate
    {
        $label = __(':package · :type', ['package' => $unit->ratePlan->name, 'type' => $unit->roomType->name]);
        $sheet = $this->packagePartyPrice->sheetParts($unit, $units);

        if ($sheet['refusal'] !== null) {
            return PlannedPartsUpdate::refused($label, $sheet['detail'] ?? $this->refusals->message($sheet['refusal']));
        }

        $currency = $unit->property->settings->currency->getCurrencyCode();
        $all = $unit->nights()->with('priceParts')->orderBy('date')->get();
        $nights = $all->where('rate_plan_id', $unit->rate_plan_id)->values();

        $prices = array_values($nights->map(fn (UnitNight $night): Money => $this->bookedPriceSplit->gross($night, $currency))->all());

        if ($prices === []) {
            return PlannedPartsUpdate::unchanged($label);
        }

        $split = $nights->map(fn (): array => [])->all();

        if ($sheet['parts'] !== null) {
            $models = RatePlanPart::query()->whereIn('id', array_keys($sheet['parts']['parts']))->orderBy('position')->orderBy('id')->with('chargeItem.transactionCode')->get();
            $split = $this->packagePriceParts->ofPackage(
                $prices,
                array_values($models->map(fn (RatePlanPart $part): StayPricePart => new StayPricePart($part, Money::of($sheet['parts']['parts'][$part->id], $currency)))->all()),
                Money::of($sheet['parts']['of'], $currency),
                $unit->ratePlan->loadMissing('inclusions')->inclusions,
                $unit->adults + $unit->children,
                array_values($nights->map(fn (UnitNight $night): bool => $night->id === $all->first()?->id)->all()),
            );
        }

        $changing = [];

        foreach ($nights as $index => $night) {
            if (! PlannedPartsUpdate::same($night->priceParts, $split[$index])) {
                $changing[$night->id] = $split[$index];
            }
        }

        if ($changing === []) {
            return PlannedPartsUpdate::unchanged($label);
        }

        $plan = $this->nightPriceChangePreview->planParts($unit, $changing);

        return $plan->isRefused()
            ? PlannedPartsUpdate::refused($label, $this->refusals->message((string) $plan->refusal))
            : PlannedPartsUpdate::room($label, $unit, $plan, $changing);
    }

    private function tour(Property $property, FacilityBooking $booking): PlannedPartsUpdate
    {
        $plan = $booking->tourRatePlan;
        $label = __(':package · :date', ['package' => $plan?->name, 'date' => $booking->booking_date->translatedFormat('j M Y')]);
        $price = $plan === null ? null : $this->packagePriceQuote->dayTourPrice($plan, CarbonImmutable::parse($booking->booking_date->toDateString()), (int) $booking->tour_adults, array_values(array_map(intval(...), $booking->childAges()->pluck('age')->all())));

        if ($price === null || $price['quote']->total === null) {
            return PlannedPartsUpdate::refused($label, $price['quote']->error ?? __('The package has no price for this date and party. Add it in Pricing rules.'));
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $parts = array_map(fn (StayPricePart $part): NightPricePart => new NightPricePart($part->part, $part->amount, Money::of($price['quote']->total, $currency)), $price['parts']);

        if (PlannedPartsUpdate::same($booking->priceParts, $parts)) {
            return PlannedPartsUpdate::unchanged($label);
        }

        $lines = FolioLine::query()
            ->where('source_type', $booking->getMorphClass())->where('source_id', $booking->id)
            ->whereNull('parent_line_id')->whereNull('reversal_of_id')->whereDoesntHave('reversal')
            ->where('kind', TransactionKind::Charge)->with('folio')->orderBy('id')->get();
        $posted = $this->facilityBookingCharge->postedIds([$booking]) !== [];

        if ($posted && $lines->isEmpty()) {
            return PlannedPartsUpdate::refused($label, __('Its charge was reversed. Charge it by hand.'));
        }

        foreach ($lines as $line) {
            if ($line->folio->status !== FolioStatus::Open) {
                return PlannedPartsUpdate::refused($label, $this->refusals->message((string) $this->folioPostability->refusalFor($line->folio)));
            }
        }

        $businessDate = $lines->isEmpty() ? null : $this->currentBusinessDate->date($property)?->toDateString();

        if ($lines->isNotEmpty() && $businessDate === null) {
            return PlannedPartsUpdate::refused($label, $this->refusals->message('no_business_date'));
        }

        $repriced = (clone $booking)->setRelation('priceParts', new EloquentCollection(array_map(fn (NightPricePart $part) => $part->toBooked(), $parts)));
        $new = $this->total($property, $repriced);
        $old = $lines->isEmpty() ? $this->total($property, $booking) : $this->posted($lines, $currency);

        if ($new === null || $old === null) {
            return PlannedPartsUpdate::refused($label, $this->refusals->message('nationality_required'));
        }

        return PlannedPartsUpdate::tour($label, $booking, $parts, $old, $new, array_values($lines->all()), $lines->first()?->folio, $businessDate);
    }

    /**
     * What the booking posts, with tax; null when a tax cannot be worked out.
     */
    private function total(Property $property, FacilityBooking $booking): ?Money
    {
        $charge = $this->facilityBookingCharge->for($property, $booking);
        $total = Money::zero($property->settings->currency->getCurrencyCode());

        foreach ($charge === null ? [] : [$charge['tax'], ...array_column($charge['parts'], 'tax')] as $tax) {
            if (! $tax->isCalculated() || $tax->grossAmount === null) {
                return null;
            }

            $total = $total->plus($tax->grossAmount);
        }

        return $total;
    }

    /**
     * @param  Collection<int, FolioLine>  $lines
     */
    private function posted(Collection $lines, string $currency): Money
    {
        $all = $lines->concat(FolioLine::query()->whereIn('parent_line_id', $lines->pluck('id'))->whereDoesntHave('reversal')->get());

        return $all->reduce(fn (Money $sum, FolioLine $line): Money => $sum->plus($line->amount), Money::zero($currency));
    }

    /** @return Builder<ReservationUnit> */
    private function unitQuery(Reservation $reservation): Builder
    {
        return ReservationUnit::query()->where('reservation_id', $reservation->id)->whereIn('status', self::UNIT_STATUSES)
            ->whereHas('ratePlan', fn ($plan) => $plan->where('fixed_nights', '>', 0));
    }

    /** @return Builder<FacilityBooking> */
    private function tourQuery(Reservation $reservation): Builder
    {
        return FacilityBooking::query()->where('reservation_id', $reservation->id)->whereNotNull('tour_rate_plan_id')
            ->whereNotNull('unit_amount')->where('status', '<>', FacilityBookingStatus::Cancelled);
    }
}
