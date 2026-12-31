<?php

namespace App\Actions\Facilities;

use App\Data\Facilities\FacilityBookingInputData;
use App\Data\Facilities\TourInputData;
use App\Models\Event;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Packages\PackagePriceQuote;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Rates\Pricing\NightPricePart;
use App\Services\Rates\Pricing\StayPricePart;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BookTour
{
    public function __construct(
        private BookFacility $bookFacility,
        private PackagePriceQuote $priceQuote,
        private CompanyRateAccess $companyRateAccess,
    ) {}

    /**
     * Book a tour (a day package) on a non-room reservation: priced from the day package for the party on its date,
     * and booked as a facility booking on the package's facility that takes a place for every guest and is charged once
     * at that price on the event folio. `$rateCompanyId` is the company to check an agent package with when it does not pay
     * the event itself: the agent of a trip (`TripCompanyRates`). See `bookOn()`.
     */
    public function forEvent(User $actor, Event $event, TourInputData $data, ?int $rateCompanyId = null): FacilityBookingResult
    {
        return $this->bookOn($actor, $event, $data, $rateCompanyId ?? $event->payer_company_id);
    }

    /**
     * Book a tour on a guest's reservation, charged to the folio picked in Charge to, as a facility booking is.
     */
    public function forReservation(User $actor, Reservation $reservation, TourInputData $data): FacilityBookingResult
    {
        return $this->bookOn($actor, $reservation, $data, $reservation->company_id);
    }

    /**
     * Refuses, writing nothing: a plan that is not an active day package of the property (`tour_not_found`), a day
     * package with no facility (`tour_facility_missing`), an agent package the payer's company may not use
     * (`tour_not_for_company`), a party or date the package has no price for (`tour_price_missing`), a changed price with
     * no reason (`tour_reason_required`), and every refusal of `BookFacility` (a full session, a closed folio). A
     * changed price is logged (`facility_bookings.tour_price_changed`). See docs/09-packages/05-day-packages.md#book-a-tour.
     */
    private function bookOn(User $actor, Event|Reservation $owner, TourInputData $data, ?int $companyId): FacilityBookingResult
    {
        $plan = RatePlan::query()->where('property_id', $owner->property_id)->dayPackages()->whereNull('archived_at')->find($data->ratePlanId);

        if ($plan === null) {
            return FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_NOT_FOUND);
        }

        if ($plan->tour_facility_id === null) {
            return FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_FACILITY_MISSING, $plan->name);
        }

        if (! $this->companyRateAccess->deskAllows($plan, $companyId)) {
            return FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_NOT_FOR_COMPANY, $plan->name);
        }

        $price = $this->priceQuote->dayTourPrice($plan, CarbonImmutable::parse($data->tourDate), $data->adults, $data->childAges);
        $quote = $price['quote'] ?? null;

        if ($price === null || $quote->total === null) {
            return FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_PRICE_MISSING, $plan->name);
        }

        $reason = trim((string) $data->overrideReason);

        if ($data->overrideTotal !== null && $reason === '') {
            return FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_REASON_REQUIRED, $plan->name);
        }

        $input = new FacilityBookingInputData(
            facilityId: $plan->tour_facility_id,
            bookingDate: $data->tourDate,
            startsAt: $data->startsAt,
            endsAt: $data->endsAt,
            quantity: $data->adults + count($data->childAges),
            children: count($data->childAges),
            unitAmount: $data->overrideTotal ?? $quote->total,
            notes: $data->notes,
            chargeTo: $data->chargeTo,
            tourRatePlanId: $plan->id,
            tourAdults: $data->adults,
            tourChildAges: $data->childAges,
        );

        return DB::transaction(function () use ($actor, $owner, $input, $data, $quote, $price, $reason): FacilityBookingResult {
            $result = $owner instanceof Event
                ? $this->bookFacility->forEvent($actor, $owner, $input)
                : $this->bookFacility->forReservation($actor, $owner, $input);

            // The parts keep the sheet's proportions, so a changed price splits the same way.
            $result->booking?->priceParts()->createMany(array_map(
                fn (StayPricePart $part): array => (new NightPricePart($part->part, $part->amount, Money::of($quote->total, $part->amount->getCurrency())))->toColumns(),
                $price['parts'],
            ));

            if (! $result->isRefused() && $data->overrideTotal !== null) {
                activity()
                    ->performedOn($owner)
                    ->causedBy($actor)
                    ->event('facility_bookings.tour_price_changed')
                    ->withProperties(['property_id' => $owner->property_id, 'facility_booking_id' => $result->booking?->id, 'sheet_price' => $quote->total, 'price' => $data->overrideTotal, 'reason' => $reason])
                    ->log('Tour price changed');
            }

            return $result;
        });
    }
}
