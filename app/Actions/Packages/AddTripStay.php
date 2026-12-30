<?php

namespace App\Actions\Packages;

use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\AddTripStayData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BillingMode;
use App\Enums\BookingSourceType;
use App\Enums\PackageStayRole;
use App\Enums\PricingBasis;
use App\Enums\ReservationStatus;
use App\Enums\SellUnit;
use App\Enums\UnitStatus;
use App\Models\BookingSource;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\Trip;
use App\Models\User;
use App\Services\Packages\AddTripStayOptions;
use App\Services\Packages\TripGuests;
use App\Services\Packages\TripLodges;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AddTripStay
{
    public function __construct(
        private CreateBooking $createBooking,
        private TripLodges $tripLodges,
        private TripGuests $tripGuests,
    ) {}

    /**
     * Book one more stay of the reservation's trip, in one transaction: a reservation at the picked lodge on the picked
     * plan, priced by `CreateBooking` as on the booking form, with the reservation's live rooms (each with its adults and
     * children) on one room type, its guests (`BringGuestToProperty`) and its remarks. It is linked as a paid stay (`stay`). A
     * reservation in no trip becomes the lead of a new trip, with this lodge as the trip lodge. A stay at the trip lodge
     * gets the lead's company, billing, sales person and segment; a stay at another lodge books Master folio pays on its
     * first active Direct source. Refused once the trip invoice is issued (`trip_invoice_issued`).
     *
     * Refuses, writing nothing: a reservation with no live room (`reservation_not_live`); a lodge outside the group or
     * one where the actor has no `reservations.manage` (`partner_access_denied`); a plan that is archived, complimentary,
     * day use or of another lodge (`stay_plan_invalid`); dates that overlap another live stay of the trip (`legs_overlap`);
     * a lodge of another company than the trip's paid stays (`trip_suppliers_differ`); a party (`AddTripStayOptions::parties`) with more adults or children than one room of the picked room type takes (`trip_room_too_small`); another lodge with no Direct source
     * (`partner_source_missing`); and any refusal of `CreateBooking`. Logs `trip.stay_added` on the lead.
     * See docs/09-packages/04-cross-property-packages.md#add-stay-to-trip.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation, AddTripStayData $data): PackageBookingResult
    {
        $reservation->loadMissing(['packageStay', 'units.childAges', 'units.roomType', 'remarks']);
        $rooms = $reservation->units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory())->sortBy('id')->values();

        if ($reservation->status === ReservationStatus::Cancelled || $rooms->isEmpty()) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_RESERVATION_NOT_LIVE);
        }

        $lodge = $data->propertyId === $property->id ? $property : Property::query()->find($data->propertyId);

        if ($lodge === null || ! $this->tripLodges->canBookAt($actor, $property, $lodge)) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED);
        }

        $plan = RatePlan::query()->where('property_id', $lodge->id)->active()->forStays()
            ->where('pricing_basis', '<>', PricingBasis::DayUse)->find($data->ratePlanId);

        if ($plan === null || $plan->is_complimentary) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_STAY_PLAN_INVALID);
        }

        $own = $reservation->packageStay;
        $links = $own === null ? collect() : PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->with(['property', 'reservation:id,status'])
            ->withMin(['reservationUnits as arrival' => fn ($units) => $units->whereIn('status', $this->liveStatuses())], 'arrival_date')
            ->withMax(['reservationUnits as departure' => fn ($units) => $units->whereIn('status', $this->liveStatuses())], 'departure_date')
            ->get();

        if ($this->overlaps($reservation, $rooms, $links, $data)) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_LEGS_OVERLAP);
        }

        $paidLodges = $links
            ->filter(fn (PackageStay $link): bool => $link->role !== PackageStayRole::Partner && $link->reservation->status !== ReservationStatus::Cancelled)
            ->map(fn (PackageStay $link): Property => $link->property)
            ->push($lodge);

        if ($own === null) {
            $paidLodges->push($property);
        }

        if (! $this->tripLodges->oneCompany($paidLodges)) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER);
        }

        $trip = $own === null ? null : Trip::query()->with(['property', 'leadReservation.bookingSource'])->find($own->package_group_id);

        if ($trip?->invoiced_at !== null) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED);
        }

        $lead = $trip->leadReservation ?? $reservation;
        $tripLodge = $trip->property ?? $property;
        $isTripLodge = $lodge->id === $tripLodge->id;
        $source = $isTripLodge ? $lead->bookingSource : BookingSource::query()->where('property_id', $lodge->id)
            ->where('type', BookingSourceType::Direct)->active()->ordered()->first();

        if ($source === null) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_SOURCE_MISSING);
        }

        if ($this->tooSmall($lodge, $rooms, $data)) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_ROOM_TOO_SMALL);
        }

        $units = $this->units($lodge, $plan, $rooms, $data);

        try {
            return DB::transaction(function () use ($actor, $reservation, $own, $trip, $lead, $tripLodge, $isTripLodge, $lodge, $plan, $source, $units, $links): PackageBookingResult {
                $result = ($this->createBooking)($actor, $lodge, new NewBookingData(
                    bookingSource: $source,
                    units: $units,
                    guests: $this->tripGuests->tabsFor($reservation, count($units)),
                    billingMode: $isTripLodge ? $lead->billing_mode : BillingMode::MasterPays,
                    collectedTaxesPayer: $isTripLodge ? $lead->collected_taxes_payer : null,
                    externalReference: $lead->external_reference,
                    notes: __('Part of trip :reference (:property).', ['reference' => $lead->reference, 'property' => $tripLodge->name]),
                    companyId: $isTripLodge ? $lead->company_id : null,
                    salesPersonId: $isTripLodge ? $lead->sales_person_id : null,
                    marketSegmentId: $isTripLodge ? $lead->market_segment_id : null,
                    remarks: $reservation->remarks->mapWithKeys(fn (ReservationRemark $remark): array => [$remark->kind->value => $remark->body])->all(),
                ));

                if ($result->isRefused()) {
                    throw new PackageRefused(PackageBookingResult::fromBooking($result, 0));
                }

                $stay = $result->reservation;
                $groupId = $own->package_group_id ?? (string) Str::uuid();

                if ($own === null) {
                    Trip::query()->create(['id' => $groupId, 'property_id' => $reservation->property_id, 'lead_reservation_id' => $reservation->id]);
                    $this->link($groupId, $reservation, $reservation, 1);
                } elseif ($trip === null) {
                    Trip::query()->create(['id' => $groupId, 'property_id' => $own->selling_property_id, 'lead_reservation_id' => $own->selling_reservation_id]);
                }

                $anchor = $own === null ? $reservation : Reservation::query()->findOrFail($own->selling_reservation_id);
                $lastOrder = max((int) $links->max('leg_order'), (int) PackageExternalLeg::query()->where('selling_reservation_id', $anchor->id)->max('leg_order'), 1);
                $this->link($groupId, $stay, $anchor, $lastOrder + 1);

                activity()
                    ->performedOn($own === null ? $reservation : $lead)
                    ->causedBy($actor)
                    ->event('trip.stay_added')
                    ->withProperties([
                        'property_id' => $lodge->id,
                        'package_group_id' => $groupId,
                        'reservation_id' => $stay->id,
                        'rate_plan_id' => $plan->id,
                    ])
                    ->log('Stay added to trip');

                return PackageBookingResult::created(null, [], $own === null ? $reservation : $lead, [$stay]);
            });
        } catch (PackageRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * Whether a party does not fit one room of the picked room type: more adults or children than it takes. A room type
     * sold by the bed books a bed for each guest, so it always fits.
     *
     * @param  Collection<int, ReservationUnit>  $rooms
     */
    private function tooSmall(Property $lodge, Collection $rooms, AddTripStayData $data): bool
    {
        $roomType = RoomType::query()->where('property_id', $lodge->id)->find($data->roomTypeId);

        return $roomType !== null && $roomType->sell_unit !== SellUnit::Bed && array_any(
            AddTripStayOptions::parties($rooms),
            fn (array $party): bool => $party['adults'] > $roomType->max_adults || count($party['childAges']) > $roomType->max_children,
        );
    }

    /**
     * The new stay's units: each party of the reservation's live units (`AddTripStayOptions::parties`: each room, and
     * its dorm beds as one party), with its adults and children, on the picked room type. A room type sold by the bed
     * books a bed for each guest.
     *
     * @param  Collection<int, ReservationUnit>  $rooms
     * @return list<NewUnitData>
     */
    private function units(Property $lodge, RatePlan $plan, Collection $rooms, AddTripStayData $data): array
    {
        $roomType = RoomType::query()->where('property_id', $lodge->id)->find($data->roomTypeId);
        $units = [];

        foreach (AddTripStayOptions::parties($rooms) as $party) {
            foreach (PackageLineInputData::forRoom($roomType, $data->roomTypeId, $party['adults'], $party['childAges']) as $line) {
                for ($bed = 0; $bed < max(1, $line->beds); $bed++) {
                    $units[] = new NewUnitData(
                        roomTypeId: $line->roomTypeId,
                        ratePlanId: $plan->id,
                        arrivalDate: $data->arrivalDate,
                        departureDate: $data->departureDate,
                        adults: $line->adults,
                        childAges: $line->childAges,
                    );
                }
            }
        }

        return $units;
    }

    /**
     * Whether the new dates overlap a live stay of the trip, a third-party hotel of it, or, for a reservation in no trip,
     * the reservation's own live rooms. The end must be after the start.
     *
     * @param  Collection<int, ReservationUnit>  $rooms
     * @param  Collection<int, PackageStay>  $links
     */
    private function overlaps(Reservation $reservation, Collection $rooms, Collection $links, AddTripStayData $data): bool
    {
        if ($data->departureDate->lessThanOrEqualTo($data->arrivalDate)) {
            return true;
        }

        $taken = $links->isEmpty()
            ? [[$rooms->min('arrival_date'), $rooms->max('departure_date')]]
            : $links->filter(fn (PackageStay $link): bool => $link->getAttribute('arrival') !== null)
                ->map(fn (PackageStay $link): array => [$link->getAttribute('arrival'), $link->getAttribute('departure')])
                ->concat(PackageExternalLeg::query()->where('selling_reservation_id', $links->first()->selling_reservation_id)->get()
                    ->map(fn (PackageExternalLeg $leg): array => [$leg->arrival_date, $leg->departure_date]))
                ->all();

        foreach ($taken as [$arrival, $departure]) {
            if ($data->arrivalDate->lessThan(CarbonImmutable::parse($departure)) && CarbonImmutable::parse($arrival)->lessThan($data->departureDate)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function liveStatuses(): array
    {
        return array_map(fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory());
    }

    private function link(string $groupId, Reservation $reservation, Reservation $anchor, int $order): void
    {
        PackageStay::query()->create([
            'package_group_id' => $groupId,
            'selling_reservation_id' => $anchor->id,
            'selling_property_id' => $anchor->property_id,
            'reservation_id' => $reservation->id,
            'property_id' => $reservation->property_id,
            'role' => PackageStayRole::Stay,
            'leg_order' => $order,
        ]);
    }
}
