<?php

namespace App\Actions\Packages;

use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BillingMode;
use App\Enums\BookingSourceType;
use App\Enums\PackageStayRole;
use App\Enums\PricingBasis;
use App\Models\BookingSource;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Packages\PackageBedSharing;
use App\Services\Packages\PackagePriceQuote;
use App\Services\Packages\TripCompanyRates;
use App\Services\Packages\TripGuests;
use App\Services\Packages\TripLodges;
use App\Services\Rates\PricingBasisLock;
use Brick\Math\BigDecimal;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Brick\Money\SplitMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreatePackageBooking
{
    public function __construct(
        private CreateBooking $createBooking,
        private PackagePriceQuote $priceQuote,
        private PackageBedSharing $bedSharing,
        private TripLodges $tripLodges,
        private TripGuests $tripGuests,
        private PricingBasisLock $pricingBasisLock,
        private AddDayTrip $addDayTrip,
        private TripCompanyRates $tripCompanyRates,
    ) {}

    /**
     * Book a trip in one transaction: one reservation per estatell stay, through `CreateBooking`, linked in
     * `package_stays` and a `trips` row, and one `package_external_legs` row per third-party hotel. The trip lodge is the
     * lodge the page is on; its first stay is the lead reservation and gets the booker, the company and the billing.
     *
     * A stay with its own `ratePlanId` is a paid stay on that plan of its lodge (a room rate or a package), priced by
     * `CreateBooking` as on the booking form. When the trip starts from a package (`ratePlanId` of the data, a package with
     * an itinerary at this lodge or a group lodge), the package's stay without a plan of its own carries the whole package
     * price (`PackagePriceQuote`, from the first package stay), and each partner lodge books on the complimentary plan its
     * package leg names, at 0.00. `overrideTotal` replaces the package price and needs a reason. A free infant in a dorm
     * shares an adult's bed (`PackageBedSharing`). Guests and remarks are copied to every lodge.
     * Then each day trip is added to the trip (`AddDayTrip`); a refused one rolls everything back.
     *
     * Refuses, writing nothing: a plan that is not an active package this user can book (`package_not_found`); a package
     * without exactly one seller stay (`seller_leg_required`); no stay at this lodge (`trip_lodge_missing`); a stay with no
     * plan and no package (`rate_plan_required`); a paid stay's plan that is archived, complimentary or of another lodge
     * (`stay_plan_invalid`); stays that overlap (`legs_overlap`); a lodge outside the property's group, or a partner lodge
     * not in the package (`partner_not_in_package`); a lodge where the actor has no `reservations.manage`
     * (`partner_access_denied`); paid stays at lodges of different companies (`trip_suppliers_differ`); another lodge with
     * no active Direct booking source (`partner_source_missing`); an override with no reason (`reason_required`, on the
     * stay for a paid stay's changed total). A paid stay's `overrideTotal` books it at that total, shared equally over its
     * rooms and beds, logged in `changed_stays`. A refusal
     * of `CreateBooking` comes back with the stay's index. Logs `package.booked` (or `trip.booked` without a package) on the
     * lead reservation. See docs/09-packages/04-cross-property-packages.md#booking.
     */
    public function __invoke(User $actor, Property $property, PackageBookingData $data): PackageBookingResult
    {
        $plan = null;

        if ($data->ratePlanId !== null) {
            $plan = RatePlan::query()->whereNull('archived_at')->with('property')->find($data->ratePlanId);

            if ($plan === null || $plan->pricing_basis !== PricingBasis::Package || ! $this->tripLodges->canBookAt($actor, $property, $plan->property)) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND);
            }

            foreach ($data->legs as $leg) {
                if (! $leg->isPaidStay()) {
                    $leg->lines = $this->bedSharing->lines($plan, $leg->lines);
                }
            }
        }

        $sellerLegs = $plan === null ? [] : array_keys(array_filter($data->legs, fn (PackageLegInputData $leg): bool => ! $leg->isPaidStay() && $leg->propertyId === $plan->property_id));

        if ($plan !== null && count($sellerLegs) !== 1) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_SELLER_LEG_REQUIRED);
        }

        $sellerIndex = $sellerLegs[0] ?? null;
        $leadIndex = $sellerIndex !== null && $data->legs[$sellerIndex]->propertyId === $property->id
            ? $sellerIndex
            : array_key_first(array_filter($data->legs, fn (PackageLegInputData $leg): bool => $leg->propertyId === $property->id));

        if ($leadIndex === null) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_TRIP_LODGE_MISSING);
        }

        $refusal = $this->checkLegs($actor, $property, $plan, $data);

        if ($refusal !== null) {
            return $refusal;
        }

        if ($data->overrideTotal !== null && trim((string) $data->overrideReason) === '') {
            return PackageBookingResult::refused(BookingResult::REFUSAL_REASON_REQUIRED);
        }

        $totals = [];
        $packageParts = [];
        $quoted = null;

        if ($plan !== null) {
            $packageStart = collect($data->legs)->first(fn (PackageLegInputData $leg): bool => ! $leg->isPaidStay())->arrivalDate;
            $quote = $this->priceQuote->lines($plan, $packageStart, $data->legs[$sellerIndex]->lines);

            if ($quote['refusal'] !== null) {
                return PackageBookingResult::refused($quote['refusal'], $sellerIndex, $quote['lineIndex'], $quote['detail']);
            }

            $quoted = Money::sum(...$quote['totals']);
            $packageParts = $quote['parts'];
            $totals = $data->overrideTotal === null ? $quote['totals'] : $this->shareOverride($data->overrideTotal, $quote['totals']);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $plan, $data, $sellerIndex, $leadIndex, $totals, $packageParts, $quoted): PackageBookingResult {
                $groupId = (string) Str::uuid();
                $order = array_values(array_unique(array_merge([$leadIndex], $sellerIndex === null ? [] : [$sellerIndex], array_keys($data->legs))));
                $booked = [];
                $lead = null;
                $seller = null;
                $sellerLodge = $property;
                $partners = [];
                $stays = [];
                $changedStays = [];

                foreach ($order as $index) {
                    $leg = $data->legs[$index];

                    if ($leg->isThirdParty()) {
                        continue;
                    }

                    $legProperty = $leg->propertyId === $property->id ? $property : Property::query()->findOrFail($leg->propertyId);
                    $source = $legProperty->id === $property->id ? $data->bookingSource : (BookingSource::query()->where('property_id', $legProperty->id)->where('type', BookingSourceType::Direct)->active()->ordered()->first()
                        ?? throw new PackageRefused(PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_SOURCE_MISSING, $index)));
                    $guests = $lead === null ? $data->guests : $this->tripGuests->tabsFor($lead, array_sum(array_map(fn ($line): int => max(1, $line->beds), $leg->lines)));

                    // Only a package plan sets a seller leg, so $plan is set here.
                    if ($index === $sellerIndex) {
                        $reason = $data->overrideTotal === null ? __('Package price') : trim((string) $data->overrideReason);
                        $reservation = $this->book($actor, $property, $legProperty, $source, $leg, $guests, $index, $data,
                            fn (int $line): array => [$plan->id, $totals[$line], $reason], $this->tripNote($lead, $property, $data->notes), true, $packageParts);
                        $seller = $reservation;
                        $sellerLodge = $legProperty;
                    } elseif ($leg->isPaidStay()) {
                        $lineTotals = $this->stayLineTotals($leg, $legProperty);
                        $reason = $leg->overrideTotal === null ? null : trim((string) $leg->overrideReason);
                        $reservation = $this->book($actor, $property, $legProperty, $source, $leg, $guests, $index, $data,
                            fn (int $line): array => [(int) $leg->ratePlanId, $lineTotals[$line] ?? null, $reason], $this->tripNote($lead, $property, $data->notes), false);
                        if ($lead !== null) {
                            $stays[] = $reservation;
                        }
                        if ($reason !== null) {
                            $changedStays[] = ['reservation_id' => $reservation->id, 'total' => (string) $leg->overrideTotal, 'reason' => $reason];
                        }
                    } else {
                        $partnerPlanId = (int) RatePlanPackageLeg::query()->where('rate_plan_id', $plan?->id)->where('leg_property_id', $legProperty->id)->value('partner_rate_plan_id');
                        $note = $seller === null
                            ? __('Part of package :package at :property.', ['package' => $plan?->name, 'property' => $plan?->property->name])
                            : __('Part of package :reference (:property).', ['reference' => $seller->reference, 'property' => $sellerLodge->name]);
                        $reservation = $this->book($actor, $property, $legProperty, $source, $leg, $guests, $index, $data,
                            fn (int $line): array => [$partnerPlanId, Money::zero($totals[0]->getCurrency()), $note], trim($note.' '.(string) $data->notes), true);
                        if ($lead !== null) {
                            $partners[] = $reservation;
                        }
                    }

                    $lead ??= $reservation;
                    $booked[$index] = $reservation;
                }

                // The package was priced before its stays were saved.
                if ($plan !== null && $this->pricingBasisLock->changedSince($plan)) {
                    throw new PackageRefused(PackageBookingResult::refused(PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND));
                }

                $anchor = $seller ?? $lead;
                Trip::query()->create(['id' => $groupId, 'property_id' => $property->id, 'lead_reservation_id' => $lead->id]);

                foreach ($data->legs as $index => $leg) {
                    if ($leg->isThirdParty()) {
                        $external = new PackageExternalLeg([
                            'leg_order' => $index + 1,
                            'hotel_name' => trim((string) $leg->hotelName),
                            'arrival_date' => $leg->arrivalDate,
                            'departure_date' => $leg->departureDate,
                            'confirmation_number' => filled($leg->confirmationNumber) ? trim((string) $leg->confirmationNumber) : null,
                            'notes' => filled($leg->notes) ? trim((string) $leg->notes) : null,
                        ]);
                        $external->property_id = $anchor->property_id;
                        $external->selling_reservation_id = $anchor->id;
                        $external->save();

                        continue;
                    }

                    $role = match (true) {
                        $index === $sellerIndex => PackageStayRole::Seller,
                        $leg->isPaidStay() => PackageStayRole::Stay,
                        default => PackageStayRole::Partner,
                    };
                    $this->link($groupId, $booked[$index], $anchor, $role, $index);
                }

                activity()
                    ->performedOn($lead)
                    ->causedBy($actor)
                    ->event($plan === null ? 'trip.booked' : 'package.booked')
                    ->withProperties([
                        'property_id' => $property->id,
                        'rate_plan_id' => $plan?->id,
                        'package_group_id' => $groupId,
                        'quoted_total' => $quoted === null ? null : (string) $quoted->getAmount(),
                        'total' => $totals === [] ? null : (string) Money::sum(...$totals)->getAmount(),
                        'override_reason' => $data->overrideTotal === null ? null : trim((string) $data->overrideReason),
                        'partner_reservation_ids' => array_map(fn (Reservation $partner): int => $partner->id, $partners),
                        'stay_reservation_ids' => array_map(fn (Reservation $stay): int => $stay->id, $stays),
                        'changed_stays' => $changedStays,
                    ])
                    ->log($plan === null ? 'Trip booked' : 'Package booked');

                foreach ($data->dayTrips as $index => $dayTrip) {
                    $added = ($this->addDayTrip)($actor, $property, $lead, $dayTrip);

                    if ($added->isRefused()) {
                        throw new PackageRefused(PackageBookingResult::fromDayTrip($added, $index));
                    }
                }

                return PackageBookingResult::created($seller, $partners, $lead, $stays);
            });
        } catch (PackageRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * A paid stay's changed total as one total per line: shared equally over every room and bed of the stay, the odd
     * cent to the first. An empty list when the price is not changed, so `CreateBooking` prices the stay.
     *
     * @return list<Money>
     */
    private function stayLineTotals(PackageLegInputData $leg, Property $legProperty): array
    {
        $beds = array_map(fn (PackageLineInputData $line): int => max(1, $line->beds), $leg->lines);
        $units = array_sum($beds);

        if ($leg->overrideTotal === null || $units < 1) {
            return [];
        }

        $shares = Money::of($leg->overrideTotal, $legProperty->settings->currency)->split($units, SplitMode::ToFirst);
        $totals = [];
        $offset = 0;

        foreach ($beds as $count) {
            $totals[] = Money::sum(...array_slice($shares, $offset, $count));
            $offset += $count;
        }

        return $totals;
    }

    /**
     * The note on every stay but the lead: "Part of trip {lead ref} ({trip lodge})", then the booking's notes.
     */
    private function tripNote(?Reservation $lead, Property $property, ?string $notes): ?string
    {
        if ($lead === null) {
            return $notes;
        }

        return trim(__('Part of trip :reference (:property).', ['reference' => $lead->reference, 'property' => $property->name]).' '.(string) $notes);
    }

    /**
     * Book one estatell stay through `CreateBooking` at `$legProperty`. `$price` gives each line its plan id, and for a
     * package stay its unit total and reason; a paid stay has none, so `CreateBooking` prices it. A stay at the trip lodge
     * gets the company, billing, sales person and market segment; at another lodge the company only opens its agent plans
     * (`TripCompanyRates`).
     *
     * @param  list<NewBookingGuestData>  $guests
     * @param  callable(int): array{0: int, 1: Money|null, 2: string|null}  $price
     * @param  list<array{of: string, parts: array<int, string>}|null>  $packageParts  The price parts of each line of the package's own stay.
     *
     * @throws PackageRefused
     */
    private function book(User $actor, Property $tripLodge, Property $legProperty, BookingSource $source, PackageLegInputData $leg, array $guests, int $legIndex, PackageBookingData $data, callable $price, ?string $notes, bool $packageLeg, array $packageParts = []): Reservation
    {
        $units = [];
        $rateCompanyId = $this->tripCompanyRates->companyIdAt($tripLodge, $legProperty, $data->companyId);

        foreach ($leg->lines as $index => $line) {
            [$planId, $total, $reason] = $price($index);
            $beds = max(1, $line->beds);
            $shares = $total === null ? array_fill(0, $beds, null) : $total->split($beds, SplitMode::ToFirst);

            // A bed line books one unit for each bed, each with its share of the line total.
            foreach ($shares as $share) {
                $units[] = new NewUnitData(
                    roomTypeId: $line->roomTypeId,
                    ratePlanId: $planId,
                    arrivalDate: $leg->arrivalDate,
                    departureDate: $leg->departureDate,
                    adults: $line->adults,
                    childAges: $line->childAges,
                    beds: 1,
                    overrideTotal: $share === null ? null : (string) $share->getAmount(),
                    overrideReason: $reason,
                    packageLeg: $packageLeg,
                    packageParts: $packageParts[$index] ?? null,
                    rateCompanyId: $rateCompanyId,
                );
            }
        }

        $isTripLodge = $legProperty->id === $tripLodge->id;
        $result = ($this->createBooking)($actor, $legProperty, new NewBookingData(
            bookingSource: $source,
            units: $units,
            guests: $guests,
            billingMode: $isTripLodge ? $data->billingMode : BillingMode::MasterPays,
            collectedTaxesPayer: $isTripLodge ? $data->collectedTaxesPayer : null,
            companyId: $isTripLodge ? $data->companyId : null,
            creditOverrideReason: $isTripLodge ? $data->creditOverrideReason : null,
            salesPersonId: $isTripLodge ? $data->salesPersonId : null,
            marketSegmentId: $isTripLodge ? $data->marketSegmentId : null,
            externalReference: $data->externalReference,
            notes: filled($notes) ? mb_substr((string) $notes, 0, 2000) : null,
            remarks: $data->remarks,
            activities: $leg->activities,
        ));

        if ($result->isRefused()) {
            throw new PackageRefused(PackageBookingResult::fromBooking($result, $legIndex));
        }

        return $result->reservation;
    }

    private function link(string $groupId, Reservation $reservation, Reservation $seller, PackageStayRole $role, int $legIndex): void
    {
        PackageStay::query()->create([
            'package_group_id' => $groupId,
            'selling_reservation_id' => $seller->id,
            'selling_property_id' => $seller->property_id,
            'reservation_id' => $reservation->id,
            'property_id' => $reservation->property_id,
            'role' => $role,
            'leg_order' => $legIndex + 1,
        ]);
    }

    /**
     * The stays must not overlap; a gap between them is allowed. Every lodge other than this one must be in the
     * property's group with `reservations.manage` for the actor. A partner stay's lodge must be in the package's legs
     * with a partner plan that is not archived. A paid stay needs an active, non-complimentary plan of its own lodge that
     * sells stays; a stay with no plan needs a package. Paid stays at more than one lodge need one company: the lodges
     * with company details set must have the same legal name, TIN and SST registration. A third-party stay needs a hotel name.
     */
    private function checkLegs(User $actor, Property $property, ?RatePlan $plan, PackageBookingData $data): ?PackageBookingResult
    {
        $packageProperties = $plan === null ? [] : RatePlanPackageLeg::query()->where('rate_plan_id', $plan->id)->whereHas('partnerRatePlan', fn ($partnerPlan) => $partnerPlan->whereNull('archived_at'))->pluck('leg_property_id')->all();
        $paidPropertyIds = [];
        $previous = null;

        foreach ($data->legs as $index => $leg) {
            if ($leg->departureDate->lessThanOrEqualTo($leg->arrivalDate) || ($previous !== null && $leg->arrivalDate->lessThan($previous))) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_LEGS_OVERLAP, $index);
            }

            $previous = $leg->departureDate;

            if ($leg->isThirdParty()) {
                if (trim((string) $leg->hotelName) === '') {
                    return PackageBookingResult::refused(PackageBookingResult::REFUSAL_HOTEL_NAME_REQUIRED, $index);
                }

                continue;
            }

            if ($leg->lines === []) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_LINES_REQUIRED, $index);
            }

            if (! $leg->isPaidStay() && $plan === null) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_RATE_PLAN_REQUIRED, $index);
            }

            $legProperty = $leg->propertyId === $property->id ? $property : Property::query()->with('eInvoiceSetting')->find($leg->propertyId);

            if ($legProperty === null || ($legProperty->id !== $property->id && ($property->property_group_id === null || $legProperty->property_group_id !== $property->property_group_id))) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_NOT_IN_PACKAGE, $index);
            }

            if (! $this->tripLodges->canBookAt($actor, $property, $legProperty)) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED, $index);
            }

            if ($leg->isPaidStay()) {
                $stayPlan = RatePlan::query()->where('property_id', $legProperty->id)->active()->forStays()->where('pricing_basis', '<>', PricingBasis::DayUse)->find($leg->ratePlanId);

                if ($stayPlan === null || $stayPlan->is_complimentary) {
                    return PackageBookingResult::refused(PackageBookingResult::REFUSAL_STAY_PLAN_INVALID, $index);
                }

                if ($leg->overrideTotal !== null && trim((string) $leg->overrideReason) === '') {
                    return PackageBookingResult::refused(BookingResult::REFUSAL_REASON_REQUIRED, $index);
                }

                $paidPropertyIds[$legProperty->id] = $legProperty;

                continue;
            }

            if ($legProperty->id === $plan?->property_id) {
                $paidPropertyIds[$legProperty->id] = $legProperty;

                continue;
            }

            if (! in_array($legProperty->id, $packageProperties, true)) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_NOT_IN_PACKAGE, $index);
            }
        }

        if (! $this->tripLodges->oneCompany($paidPropertyIds)) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER);
        }

        return null;
    }

    /**
     * Split a typed package total over the selling lodge's lines in proportion to their quoted prices.
     *
     * @param  list<Money>  $quoted
     * @return list<Money>
     */
    private function shareOverride(string $overrideTotal, array $quoted): array
    {
        $currency = $quoted[0]->getCurrency();
        $total = Money::of(BigDecimal::of($overrideTotal), $currency);
        $ratios = array_map(fn (Money $money): string => (string) max(1, $money->getMinorAmount()->toInt()), $quoted);

        return $total->allocate($ratios, AllocationMode::FloorToLargestRemainder);
    }
}
