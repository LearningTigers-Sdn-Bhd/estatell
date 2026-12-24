<?php

namespace App\Services\BookingEngine;

use App\Actions\Reservations\ReservationResult;
use App\Data\BookingEngine\NewBookingHoldLineData;
use App\Enums\SellUnit;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\Property\GuestAges;
use App\Services\Rates\DynamicRates;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use App\Services\Reservations\ReservationRefusals;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a guest can book for a stay: each active room type of each public rate plan, for one room with the party, or one
 * bed for one adult. It reads only. With no nationality, a guest is priced as a local guest, and the hold prices again
 * with the real one. See docs/29-booking-engine/02-api.md.
 */
class BookingOffers
{
    public const string REFUSAL_TOO_MANY_ADULTS = 'too_many_adults';

    public const string REFUSAL_TOO_MANY_CHILDREN = 'too_many_children';

    public const string REFUSAL_RESTRICTED = 'restricted';

    public function __construct(
        private OnlineStayPrice $onlineStayPrice,
        private RateQuoteService $rateQuoteService,
        private RestrictionCheck $restrictionCheck,
        private AvailabilityService $availability,
        private ReservationRefusals $refusals,
        private GuestAges $guestAges,
    ) {}

    /**
     * @param  list<int>  $childAges
     * @return list<BookingOffer>
     */
    public function forStay(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, int $adults, array $childAges, ?string $nationality): array
    {
        $plans = $this->plansOnSale($property);
        $nights = $this->availability->nightsForRoomTypes($plans->flatMap(fn (RatePlan $plan) => $plan->roomTypes)->unique('id')->all(), $arrival, $departure);
        $policy = $this->cancellationPolicy($property);
        $context = $this->onlineStayPrice->context($property);
        $nationality = filled($nationality) ? $nationality : $property->country_code;
        $party = $this->partyForLimits($property, $adults, $childAges, $this->ageGroups($property, $childAges));
        $offers = [];

        foreach ($plans as $plan) {
            foreach ($plan->roomTypes as $roomType) {
                $offers[] = $this->offer($context, $plan, $roomType, $nights[$roomType->id] ?? [], $policy, $arrival, $departure, $adults, $childAges, $party, $nationality);
            }
        }

        return $offers;
    }

    /**
     * The offer of each line a guest chose, in order, with the same rules as `forStay()`. A line is null when its plan is
     * not sold online or does not sell its room type. A bed line takes one adult and no children.
     *
     * @param  list<NewBookingHoldLineData>  $lines
     * @return list<BookingOffer|null>
     */
    public function forLines(Property $property, CarbonImmutable $arrival, CarbonImmutable $departure, array $lines, string $nationality): array
    {
        /** @var Collection<int, RatePlan> $plans */
        $plans = $this->plans($property)->whereKey(array_map(fn (NewBookingHoldLineData $line): int => $line->ratePlanId, $lines))->get()->keyBy('id');
        $nights = $this->availability->nightsForRoomTypes($plans->flatMap(fn (RatePlan $plan) => $plan->roomTypes)->unique('id')->all(), $arrival, $departure);
        $policy = $this->cancellationPolicy($property);
        $context = $this->onlineStayPrice->context($property);

        $ageGroups = $this->ageGroups($property, array_merge(...array_map(fn (NewBookingHoldLineData $line): array => $line->childAges, $lines)));

        return array_map(function (NewBookingHoldLineData $line) use ($property, $ageGroups, $plans, $nights, $policy, $context, $arrival, $departure, $nationality): ?BookingOffer {
            $plan = $plans->get($line->ratePlanId);
            $roomType = $plan?->roomTypes->firstWhere('id', $line->roomTypeId);

            return $plan === null || $roomType === null
                ? null
                : $this->offer($context, $plan, $roomType, $nights[$roomType->id] ?? [], $policy, $arrival, $departure, $line->adults, $line->childAges, $this->partyForLimits($property, $line->adults, $line->childAges, $ageGroups), $nationality, oneBedPerLine: true);
        }, $lines);
    }

    /**
     * The plans a guest can book online, each with the active room types it sells, in display order.
     *
     * @return Collection<int, RatePlan>
     */
    public function plansOnSale(Property $property): Collection
    {
        return $this->plans($property)->get();
    }

    /**
     * @return Builder<RatePlan>
     */
    private function plans(Property $property): Builder
    {
        return RatePlan::query()
            ->where('property_id', $property->id)
            ->bookableOnline()
            ->ordered()
            ->with(['inclusions.chargeItem.transactionCode', 'roomTypes' => fn ($roomTypes) => $roomTypes->active()->ordered()]);
    }

    private function cancellationPolicy(Property $property): ?RoomRevenuePolicy
    {
        return RoomRevenuePolicy::query()->where('property_id', $property->id)->where('code', SystemTransactionCode::CancellationRevenue)->first();
    }

    /**
     * The property's age groups, read once for all the offers. A party with no children needs none.
     *
     * @param  list<int>  $childAges
     * @return Collection<int, PropertyAgeGroup>
     */
    private function ageGroups(Property $property, array $childAges): Collection
    {
        return $childAges === [] ? new Collection : $this->guestAges->groups($property);
    }

    /**
     * The party as a room's limits count it: a child past the property's age groups is an adult, as in the price.
     *
     * @param  list<int>  $childAges
     * @param  Collection<int, PropertyAgeGroup>  $ageGroups
     * @return array{adults: int, childAges: list<int>, countedAsAdults: list<int>, adultsFrom: int|null}
     */
    private function partyForLimits(Property $property, int $adults, array $childAges, Collection $ageGroups): array
    {
        return [...$this->guestAges->split($property, $adults, $childAges, $ageGroups), 'adultsFrom' => $this->guestAges->adultsFrom($property, $ageGroups)];
    }

    /**
     * Says why a guest entered as a child took an adult's place, so the limit makes sense to them.
     *
     * @param  array{adults: int, childAges: list<int>, countedAsAdults: list<int>, adultsFrom: int|null}  $party
     */
    private function tooManyAdultsMessage(RoomType $roomType, array $party): string
    {
        $message = __('This room takes at most :count adults.', ['count' => $roomType->max_adults]);

        if ($party['countedAsAdults'] === []) {
            return $message;
        }

        return $message.' '.($party['adultsFrom'] === null
            ? __('Children count as adults at this property.')
            : __('Guests aged :age and over count as adults.', ['age' => $party['adultsFrom']]));
    }

    /**
     * A search prices one bed for any party. A chosen line refuses a bed with more than one adult or with children, so no
     * guest is dropped without a word. `$party` is only for the room's limits: the quote and the taxes take the ages as sent.
     *
     * @param  list<NightAvailability>  $nights
     * @param  list<int>  $childAges
     * @param  array{adults: int, childAges: list<int>, countedAsAdults: list<int>, adultsFrom: int|null}  $party
     */
    private function offer(OnlinePriceContext $context, RatePlan $plan, RoomType $roomType, array $nights, ?RoomRevenuePolicy $policy, CarbonImmutable $arrival, CarbonImmutable $departure, int $adults, array $childAges, array $party, ?string $nationality, bool $oneBedPerLine = false): BookingOffer
    {
        $left = $nights === [] ? 0 : min(array_map(fn (NightAvailability $night): int => $night->available, $nights));
        $blocked = fn (string $code, string $message): BookingOffer => new BookingOffer($roomType, $plan, $left, null, $policy, $code, $message);
        $isBed = $roomType->sell_unit === SellUnit::Bed;

        if ($isBed && $oneBedPerLine && $adults > 1) {
            return $blocked(self::REFUSAL_TOO_MANY_ADULTS, __('A bed takes one adult. Send one line for each bed.'));
        }

        if ($isBed && $oneBedPerLine && $childAges !== []) {
            return $blocked(self::REFUSAL_TOO_MANY_CHILDREN, __('Dorm beds are for adults only.'));
        }

        if (! $isBed && $party['adults'] > $roomType->max_adults) {
            return $blocked(self::REFUSAL_TOO_MANY_ADULTS, $this->tooManyAdultsMessage($roomType, $party));
        }

        if (! $isBed && count($party['childAges']) > $roomType->max_children) {
            return $blocked(self::REFUSAL_TOO_MANY_CHILDREN, __('This room takes at most :count children.', ['count' => $roomType->max_children]));
        }

        $unitAdults = $isBed ? 1 : $adults;
        $unitChildAges = $isBed ? [] : $childAges;
        $quote = $this->rateQuoteService->quote(new RateQuoteRequest($plan, $roomType, $arrival, $departure, $unitAdults, $unitChildAges, 1, occupancy: $nights === [] ? null : DynamicRates::percents($nights)));

        if ($quote->isRefused()) {
            return $blocked((string) $quote->refusal, $this->refusals->message((string) $quote->refusal, $quote->refusalDate));
        }

        if ($left < 1) {
            return $blocked(ReservationResult::REFUSAL_NOT_AVAILABLE, $this->refusals->message(ReservationResult::REFUSAL_NOT_AVAILABLE));
        }

        $violations = $this->restrictionCheck->violations($plan->id, $roomType->id, $arrival, $departure);

        if ($violations !== []) {
            return $blocked(self::REFUSAL_RESTRICTED, implode(' ', $violations));
        }

        $price = $this->onlineStayPrice->price($context, $plan, $quote, $arrival, $departure, $unitAdults, $unitChildAges, $nationality);

        if ($price->isRefused()) {
            return $blocked((string) $price->refusal, __('This room cannot be booked online.'));
        }

        return new BookingOffer($roomType, $plan, $left, $price, $policy, roomTotal: $quote->total);
    }
}
