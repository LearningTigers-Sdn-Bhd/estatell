<?php

namespace App\Actions\Packages;

use App\Actions\Events\CreateEvent;
use App\Actions\Facilities\BookTour;
use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Guests\BringGuestToProperty;
use App\Data\Packages\DayTripInputData;
use App\Enums\EventStatus;
use App\Enums\PackageStayRole;
use App\Enums\ReservationStatus;
use App\Models\Event;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;
use App\Services\Packages\DayTripOptions;
use App\Services\Packages\TripCompanyRates;
use App\Services\Packages\TripLodges;
use Illuminate\Support\Facades\DB;

class AddDayTrip
{
    public function __construct(
        private StartTrip $startTrip,
        private CreateEvent $createEvent,
        private BookTour $bookTour,
        private BringGuestToProperty $bringGuestToProperty,
        private DayTripOptions $dayTripOptions,
        private TripLodges $tripLodges,
        private TripCompanyRates $tripCompanyRates,
    ) {}

    /**
     * Add a day trip to the reservation's trip, in one transaction: a Confirmed event at the lodge that sells the tour,
     * named after the tour, on its date, with its own folio, and the tour booked on it (`BookTour`). Its revenue and
     * taxes stay at that lodge; the trip's total, payment, invoice and agent bill include it. A reservation in no trip
     * becomes the lead of a new trip (`StartTrip`). At the trip lodge the lead's company pays; at another lodge, and
     * without a company, the payer is the lead's booker, brought to that lodge (`BringGuestToProperty`); the lead's company still opens its
     * agent tours there (`TripCompanyRates`).
     *
     * Refuses, writing nothing: a reservation with no live room (`reservation_not_live`); a lodge outside the group,
     * without the Facilities feature, or where the actor lacks `events.manage` or `facilities.book`
     * (`day_trip_access_denied`); an issued trip invoice (`trip_invoice_issued`); a lodge of another company than the
     * trip's paid lodges (`trip_suppliers_differ`); and any refusal of `BookTour`. Logs `trip.day_trip_added` on the lead.
     * See docs/09-packages/04-cross-property-packages.md#day-trips.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation, DayTripInputData $data): DayTripResult
    {
        if ($reservation->status === ReservationStatus::Cancelled || ! $reservation->units()->get()->contains(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory())) {
            return DayTripResult::refused(PackageBookingResult::REFUSAL_RESERVATION_NOT_LIVE);
        }

        $lodge = $data->propertyId === $property->id ? $property : Property::query()->find($data->propertyId);

        if ($lodge === null || ! $this->dayTripOptions->canBookAt($actor, $property, $lodge)) {
            return DayTripResult::refused(DayTripResult::REFUSAL_ACCESS_DENIED, $lodge?->name);
        }

        $tour = RatePlan::query()->where('property_id', $lodge->id)->dayPackages()->whereNull('archived_at')->find($data->tour->ratePlanId);

        if ($tour === null) {
            return DayTripResult::fromTour(FacilityBookingResult::refused(FacilityBookingResult::REFUSAL_TOUR_NOT_FOUND));
        }

        try {
            return DB::transaction(fn (): DayTripResult => $this->add($actor, $reservation, $lodge, $tour, $data));
        } catch (DayTripRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * @throws DayTripRefused
     */
    private function add(User $actor, Reservation $reservation, Property $lodge, RatePlan $tour, DayTripInputData $data): DayTripResult
    {
        $trip = Trip::query()->with(['property', 'leadReservation.booker'])->lockForUpdate()->findOrFail(($this->startTrip)($reservation)->id);

        if ($trip->invoiced_at !== null) {
            throw new DayTripRefused(DayTripResult::refused(PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED));
        }

        if (! $this->tripLodges->oneCompany([...$this->paidLodges($trip), $lodge])) {
            throw new DayTripRefused(DayTripResult::refused(PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER));
        }

        $lead = $trip->leadReservation;
        $companyId = $lodge->id === $trip->property_id ? $lead->company_id : null;
        $event = ($this->createEvent)($lodge, $actor, [
            'name' => $tour->name,
            'payer_guest_id' => $companyId === null ? ($this->bringGuestToProperty)($actor, $lead->booker, $lodge)->id : null,
            'payer_company_id' => $companyId,
            'starts_on' => $data->tour->tourDate,
            'ends_on' => $data->tour->tourDate,
            'status' => EventStatus::Confirmed,
            'notes' => __('Part of trip :reference (:property).', ['reference' => $lead->reference, 'property' => $trip->property->name]),
        ]);
        $event->forceFill(['trip_id' => $trip->id])->save();
        $booked = $this->bookTour->forEvent($actor, $event, $data->tour, $this->tripCompanyRates->companyIdAt($trip->property, $lodge, $lead->company_id));

        if ($booked->isRefused()) {
            throw new DayTripRefused(DayTripResult::fromTour($booked));
        }

        activity()
            ->performedOn($lead)
            ->causedBy($actor)
            ->event('trip.day_trip_added')
            ->withProperties([
                'property_id' => $lodge->id,
                'trip_id' => $trip->id,
                'event_id' => $event->id,
                'rate_plan_id' => $tour->id,
            ])
            ->log('Day trip added to trip');

        return DayTripResult::added($event);
    }

    /**
     * The lodges whose bills the trip invoice already covers: every live stay with a price of its own, and every live
     * day trip.
     *
     * @return list<Property>
     */
    private function paidLodges(Trip $trip): array
    {
        $stays = PackageStay::query()
            ->where('package_group_id', $trip->id)
            ->where('role', '<>', PackageStayRole::Partner)
            ->whereHas('reservation', fn ($query) => $query->where('status', '<>', ReservationStatus::Cancelled))
            ->with('property')
            ->get();
        $dayTrips = $trip->dayTrips()->where('status', '<>', EventStatus::Cancelled)->with('property')->get();

        return [
            ...$stays->map(fn (PackageStay $stay): Property => $stay->property)->values()->all(),
            ...$dayTrips->map(fn (Event $event): Property => $event->property)->values()->all(),
        ];
    }
}
