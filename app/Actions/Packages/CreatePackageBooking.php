<?php

namespace App\Actions\Packages;

use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Enums\BillingMode;
use App\Enums\BookingSourceType;
use App\Enums\PackageStayRole;
use App\Enums\PermissionEnum;
use App\Enums\PricingBasis;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\BookingSource;
use App\Models\Guest;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Packages\PackageBedSharing;
use App\Services\Packages\PackagePriceQuote;
use App\Services\Staff\StaffProperties;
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
        private StaffProperties $staffProperties,
        private PackageBedSharing $bedSharing,
    ) {}

    /**
     * Book a cross-property package in one transaction: one reservation per estatell lodge in the itinerary, through
     * `CreateBooking`, linked in `package_stays`, and one `package_external_legs` row per third-party hotel.
     *
     * The selling lodge's units carry the whole package price (`PackagePriceQuote`, the plan's fixed price from the first
     * day of the itinerary), spread over their own nights. A partner lodge books on the complimentary plan its package
     * leg names, at 0.00, with the note "Part of package {ref}". `overrideTotal` replaces the package price and needs a
     * reason. A free infant in a dorm shares an adult's bed (`PackageBedSharing`). Guests and remarks are copied to every lodge; a partner gets the guest tabs whose unit it also has.
     *
     * Refuses, writing nothing: a plan that is not an active package of the property (`package_not_found`); no selling
     * stay or more than one (`seller_leg_required`); stays that are out of order or overlap (`legs_overlap`); a partner
     * lodge outside the property's group, not in the package or whose partner plan was archived (`partner_not_in_package`); a lodge where the actor has
     * no `reservations.manage` (`partner_access_denied`); a partner with no active Direct booking source
     * (`partner_source_missing`); an override with no reason (`reason_required`). A refusal of `CreateBooking` comes back
     * with the stay's index. Logs `package.booked` on the selling reservation. See
     * docs/09-packages/04-cross-property-packages.md#booking.
     */
    public function __invoke(User $actor, Property $property, PackageBookingData $data): PackageBookingResult
    {
        $plan = RatePlan::query()->where('property_id', $property->id)->whereNull('archived_at')->find($data->ratePlanId);

        if ($plan === null || $plan->pricing_basis !== PricingBasis::Package) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PACKAGE_NOT_FOUND);
        }

        foreach ($data->legs as $leg) {
            $leg->lines = $this->bedSharing->lines($plan, $leg->lines);
        }

        $sellerLegs = array_keys(array_filter($data->legs, fn (PackageLegInputData $leg): bool => $leg->propertyId === $property->id));

        if (count($sellerLegs) !== 1) {
            return PackageBookingResult::refused(PackageBookingResult::REFUSAL_SELLER_LEG_REQUIRED);
        }

        $refusal = $this->checkLegs($actor, $property, $plan, $data);

        if ($refusal !== null) {
            return $refusal;
        }

        if ($data->overrideTotal !== null && trim((string) $data->overrideReason) === '') {
            return PackageBookingResult::refused(BookingResult::REFUSAL_REASON_REQUIRED);
        }

        $sellerIndex = $sellerLegs[0];
        $sellerLeg = $data->legs[$sellerIndex];
        $packageStart = $data->legs[0]->arrivalDate;
        $quote = $this->priceQuote->lines($plan, $packageStart, $sellerLeg->lines);

        if ($quote['refusal'] !== null) {
            return PackageBookingResult::refused($quote['refusal'], $sellerIndex, $quote['lineIndex']);
        }

        $quoted = Money::sum(...$quote['totals']);
        $totals = $data->overrideTotal === null ? $quote['totals'] : $this->shareOverride($data->overrideTotal, $quote['totals']);

        try {
            return DB::transaction(function () use ($actor, $property, $plan, $data, $sellerIndex, $sellerLeg, $totals, $quoted): PackageBookingResult {
                $seller = $this->book($actor, $property, $data->bookingSource, $sellerLeg, $data->guests, $sellerIndex, $data,
                    fn (int $line): array => [$plan->id, $totals[$line], $data->overrideTotal === null ? __('Package price') : trim((string) $data->overrideReason)],
                    $data->notes);
                $groupId = (string) Str::uuid();
                $this->link($groupId, $seller, $seller, PackageStayRole::Seller, $sellerIndex);
                $partners = [];

                foreach ($data->legs as $index => $leg) {
                    if ($index === $sellerIndex) {
                        continue;
                    }

                    if ($leg->isThirdParty()) {
                        $external = new PackageExternalLeg([
                            'leg_order' => $index + 1,
                            'hotel_name' => trim((string) $leg->hotelName),
                            'arrival_date' => $leg->arrivalDate,
                            'departure_date' => $leg->departureDate,
                            'confirmation_number' => filled($leg->confirmationNumber) ? trim((string) $leg->confirmationNumber) : null,
                            'notes' => filled($leg->notes) ? trim((string) $leg->notes) : null,
                        ]);
                        $external->property_id = $property->id;
                        $external->selling_reservation_id = $seller->id;
                        $external->save();

                        continue;
                    }

                    $partnerProperty = Property::query()->findOrFail($leg->propertyId);
                    $partnerPlanId = (int) RatePlanPackageLeg::query()->where('rate_plan_id', $plan->id)->where('leg_property_id', $partnerProperty->id)->value('partner_rate_plan_id');
                    $source = BookingSource::query()->where('property_id', $partnerProperty->id)->where('type', BookingSourceType::Direct)->active()->ordered()->first()
                        ?? throw new PackageRefused(PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_SOURCE_MISSING, $index));
                    $note = __('Part of package :reference (:property).', ['reference' => $seller->reference, 'property' => $property->name]);
                    $partner = $this->book($actor, $partnerProperty, $source, $leg, $this->partnerGuests($seller, $leg), $index, $data,
                        fn (int $line): array => [$partnerPlanId, Money::zero($totals[0]->getCurrency()), $note],
                        trim($note.' '.(string) $data->notes));
                    $this->link($groupId, $partner, $seller, PackageStayRole::Partner, $index);
                    $partners[] = $partner;
                }

                activity()
                    ->performedOn($seller)
                    ->causedBy($actor)
                    ->event('package.booked')
                    ->withProperties([
                        'property_id' => $property->id,
                        'rate_plan_id' => $plan->id,
                        'package_group_id' => $groupId,
                        'quoted_total' => (string) $quoted->getAmount(),
                        'total' => (string) Money::sum(...$totals)->getAmount(),
                        'override_reason' => $data->overrideTotal === null ? null : trim((string) $data->overrideReason),
                        'partner_reservation_ids' => array_map(fn (Reservation $partner): int => $partner->id, $partners),
                    ])
                    ->log('Package booked');

                return PackageBookingResult::created($seller, $partners);
            });
        } catch (PackageRefused $refused) {
            return $refused->result;
        }
    }

    /**
     * Book one estatell stay through `CreateBooking`. `$price` gives each line its plan id, unit total and reason.
     *
     * @param  list<NewBookingGuestData>  $guests
     * @param  callable(int): array{0: int, 1: Money, 2: string}  $price
     *
     * @throws PackageRefused
     */
    private function book(User $actor, Property $property, BookingSource $source, PackageLegInputData $leg, array $guests, int $legIndex, PackageBookingData $data, callable $price, ?string $notes): Reservation
    {
        $units = [];

        foreach ($leg->lines as $index => $line) {
            [$planId, $total, $reason] = $price($index);
            $beds = max(1, $line->beds);

            // A bed line books one unit for each bed, each with its share of the line total.
            foreach ($total->split($beds, SplitMode::ToFirst) as $share) {
                $units[] = new NewUnitData(
                    roomTypeId: $line->roomTypeId,
                    ratePlanId: $planId,
                    arrivalDate: $leg->arrivalDate,
                    departureDate: $leg->departureDate,
                    adults: $line->adults,
                    childAges: $line->childAges,
                    beds: 1,
                    overrideTotal: (string) $share->getAmount(),
                    overrideReason: $reason,
                    packageLeg: true,
                );
            }
        }

        $isSeller = $property->id === $data->bookingSource->property_id;
        $result = ($this->createBooking)($actor, $property, new NewBookingData(
            bookingSource: $source,
            units: $units,
            guests: $guests,
            billingMode: $isSeller ? $data->billingMode : BillingMode::MasterPays,
            collectedTaxesPayer: $isSeller ? $data->collectedTaxesPayer : null,
            companyId: $isSeller ? $data->companyId : null,
            creditOverrideReason: $isSeller ? $data->creditOverrideReason : null,
            salesPersonId: $isSeller ? $data->salesPersonId : null,
            marketSegmentId: $isSeller ? $data->marketSegmentId : null,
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
     * The stays must follow each other without overlapping. Each partner lodge must be in the property's group and in
     * the package's legs with a partner plan that is not archived, and the actor needs `reservations.manage` there. A third-party stay needs a hotel name.
     */
    private function checkLegs(User $actor, Property $property, RatePlan $plan, PackageBookingData $data): ?PackageBookingResult
    {
        $activeIds = $this->staffProperties->activePropertyIds($actor);
        $packageProperties = RatePlanPackageLeg::query()->where('rate_plan_id', $plan->id)->whereHas('partnerRatePlan', fn ($partnerPlan) => $partnerPlan->whereNull('archived_at'))->pluck('leg_property_id')->all();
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

            if ($leg->propertyId === $property->id) {
                continue;
            }

            $partner = Property::query()->find($leg->propertyId);

            if ($partner === null || $property->property_group_id === null || $partner->property_group_id !== $property->property_group_id || ! in_array($partner->id, $packageProperties, true)) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_NOT_IN_PACKAGE, $index);
            }

            if (! in_array($partner->id, $activeIds, true) || ! $this->canManageAt($actor, $partner)) {
                return PackageBookingResult::refused(PackageBookingResult::REFUSAL_PARTNER_ACCESS_DENIED, $index);
            }
        }

        return null;
    }

    /**
     * Whether the actor has `reservations.manage` at the property. The permission team is switched and put back.
     */
    private function canManageAt(User $actor, Property $property): bool
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($property->id);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can(PermissionEnum::ReservationsManage->value);
        } finally {
            setPermissionsTeamId($previousTeamId);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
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

    /**
     * New guest tabs for a partner lodge, copied from the selling reservation: the booker first, then the guests of each
     * selling unit on the partner unit with the same position. Guests of a unit the partner stay does not have are left
     * off; staff add them on the partner's Guests tab. The copies have the same profile; guests are kept per lodge.
     *
     * @return list<NewBookingGuestData>
     */
    private function partnerGuests(Reservation $seller, PackageLegInputData $leg): array
    {
        $seller->loadMissing(['booker', 'units' => fn ($units) => $units->orderBy('id'), 'units.guests.guest']);
        $units = array_sum(array_map(fn ($line): int => max(1, $line->beds), $leg->lines));
        $bookerUnit = $seller->units->values()->search(fn ($unit): bool => $unit->guests->contains('guest_id', $seller->booker_guest_id));
        $tabs = [new NewBookingGuestData(profile: $this->profileOf($seller->booker), unitIndex: $bookerUnit !== false && $bookerUnit < $units ? $bookerUnit : null)];

        foreach ($seller->units->values() as $position => $unit) {
            if ($position >= $units) {
                break;
            }

            foreach ($unit->guests as $unitGuest) {
                if ($unitGuest->guest_id !== $seller->booker_guest_id) {
                    $tabs[] = new NewBookingGuestData(profile: $this->profileOf($unitGuest->guest), unitIndex: $position);
                }
            }
        }

        return $tabs;
    }

    /**
     * @return array<string, mixed>
     */
    private function profileOf(Guest $guest): array
    {
        return array_filter(
            array_intersect_key($guest->getAttributes(), array_flip(GuestProfileRules::FIELDS)),
            fn (mixed $value): bool => $value !== null,
        );
    }
}
