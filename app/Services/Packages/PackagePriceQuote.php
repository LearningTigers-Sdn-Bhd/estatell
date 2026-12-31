<?php

namespace App\Services\Packages;

use App\Data\Packages\PackageLineInputData;
use App\Data\Packages\PackageQuoteData;
use App\Data\Packages\PackageQuotePartData;
use App\Data\Packages\PackageQuoteRoomData;
use App\Enums\SellUnit;
use App\Models\RatePlan;
use App\Models\RoomType;
use App\Services\Rates\Pricing\PackagePricePart;
use App\Services\Rates\Pricing\PackagePriceParts;
use App\Services\Rates\Pricing\QuoteRefused;
use App\Services\Rates\Pricing\StayPricePart;
use App\Services\Rates\QuoteParty;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The fixed price of a cross-property package: each selling-lodge line priced as the whole package, from the package's
 * first day for the plan's `fixed_nights`, however the nights are split between lodges. The package price does not
 * change when staff move nights. Every line is priced with the whole party, so a pax tier counts every room. See
 * docs/09-packages/04-cross-property-packages.md#price.
 */
class PackagePriceQuote
{
    public function __construct(private RateQuoteService $rateQuoteService, private PackagePriceParts $packagePriceParts) {}

    /**
     * One total per line, in line order, with the price parts in it (null when it has none), or the refusal of the first line the package cannot price.
     *
     * @param  list<PackageLineInputData>  $lines
     * @return array{totals: list<Money>, parts: list<array{of: string, parts: array<int, string>}|null>, refusal: string|null, lineIndex: int|null, detail: string|null}
     */
    public function lines(RatePlan $plan, CarbonImmutable $packageStart, array $lines): array
    {
        $totals = [];
        $parts = [];
        $party = QuoteParty::ofLines(array_map(fn (PackageLineInputData $line): array => $line->partyShare(), $lines));

        foreach ($lines as $index => $line) {
            $roomType = RoomType::query()->where('property_id', $plan->property_id)->find($line->roomTypeId);

            if ($roomType === null) {
                return ['totals' => [], 'parts' => [], 'refusal' => 'room_type_not_found', 'lineIndex' => $index, 'detail' => null];
            }

            $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                $plan,
                $roomType,
                $packageStart,
                $packageStart->addDays((int) $plan->fixed_nights),
                $line->adults,
                $line->childAges,
                $line->beds,
                $party,
            ));

            if ($quote->isRefused() || $quote->total === null) {
                return ['totals' => [], 'parts' => [], 'refusal' => (string) $quote->refusal, 'lineIndex' => $index, 'detail' => $quote->refusalDetail];
            }

            $totals[] = $quote->total;
            $parts[] = $this->packagePriceParts->ofNights($quote->nights);
        }

        return ['totals' => $totals, 'parts' => $parts, 'refusal' => null, 'lineIndex' => null, 'detail' => null];
    }

    /**
     * The same price as `lines()`, with each line's parts (adults, each child, the single supplement, beds) and the pax
     * tier the price came from, for the booking page's summary. When the package cannot be priced: the message
     * naming the priced guest ranges if only the guest count has no price, else null.
     *
     * @param  list<PackageLineInputData>  $lines
     */
    public function breakdown(RatePlan $plan, CarbonImmutable $packageStart, array $lines): ?PackageQuoteData
    {
        $quote = $this->lines($plan, $packageStart, $lines);

        if ($quote['refusal'] !== null) {
            return $quote['detail'] === null ? null : PackageQuoteData::refused($quote['detail']);
        }

        $party = QuoteParty::ofLines(array_map(fn (PackageLineInputData $line): array => $line->partyShare(), $lines));
        $rooms = [];
        $tier = null;

        foreach ($lines as $index => $line) {
            $roomType = RoomType::query()->where('property_id', $plan->property_id)->findOrFail($line->roomTypeId);
            $parts = $this->rateQuoteService->packageBreakdown(new RateQuoteRequest($plan, $roomType, $packageStart, $packageStart->addDays((int) $plan->fixed_nights), $line->adults, $line->childAges, $line->beds, $party));
            $tier ??= $parts;
            $rooms[] = new PackageQuoteRoomData(
                $roomType->name,
                $line->adults * max(1, $line->beds),
                count($line->childAges),
                max(1, $line->beds),
                array_map(PackageQuotePartData::fromPart(...), $parts['parts']),
                (string) $quote['totals'][$index]->getAmount(),
            );
        }

        return new PackageQuoteData((string) Money::sum(...$quote['totals'])->getAmount(), null, $rooms, $tier['payingPax'] ?? null, $tier['minPax'] ?? null, $tier['maxPax'] ?? null);
    }

    /**
     * The price of a day package (a tour, 0 nights) for a party on its date, with its parts and pax tier: the price rows
     * with no room type, priced as a package is. Null when the tour has no price for the date or party.
     *
     * @param  list<int>  $childAges
     */
    public function dayTour(RatePlan $plan, CarbonImmutable $date, int $adults, array $childAges): ?PackageQuoteData
    {
        return $this->dayTourPrice($plan, $date, $adults, $childAges)['quote'] ?? null;
    }

    /**
     * The same price with the price parts in it, for the booking to keep.
     *
     * @param  list<int>  $childAges
     * @return array{quote: PackageQuoteData, parts: list<StayPricePart>}|null
     */
    public function dayTourPrice(RatePlan $plan, CarbonImmutable $date, int $adults, array $childAges): ?array
    {
        $tour = new RoomType(['name' => $plan->name, 'sell_unit' => SellUnit::Room, 'max_adults' => 99, 'max_children' => 99, 'base_occupancy' => 1]);
        $tour->property_id = $plan->property_id;

        try {
            $breakdown = $this->rateQuoteService->packageBreakdown(new RateQuoteRequest($plan, $tour, $date, $date, $adults, $childAges));
        } catch (QuoteRefused) {
            return null;
        }

        $total = Money::sum(...array_map(fn (PackagePricePart $part): Money => $part->amount, $breakdown['parts']));

        if (Money::sum(Money::zero($total->getCurrency()), ...array_map(fn (StayPricePart $part): Money => $part->amount, $breakdown['priceParts']))->isGreaterThan($total)) {
            return ['quote' => PackageQuoteData::refused(__('The price parts of the package add up to more than its price. Check them in Pricing rules.')), 'parts' => []];
        }

        return ['quote' => new PackageQuoteData(
            (string) $total->getAmount(),
            null,
            [new PackageQuoteRoomData($plan->name, $adults, count($childAges), 1, array_map(PackageQuotePartData::fromPart(...), $breakdown['parts']), (string) $total->getAmount())],
            $breakdown['payingPax'],
            $breakdown['minPax'],
            $breakdown['maxPax'],
        ), 'parts' => $breakdown['priceParts']];
    }
}
