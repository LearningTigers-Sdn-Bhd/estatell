<?php

namespace App\Services\Packages;

use App\Enums\PackageStayRole;
use App\Enums\ReservationStatus;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Folio\DateRange;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentPayment;
use App\Services\Folio\DocumentTotals;
use App\Services\Property\AmountInWords;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The whole trip of a reservation for the guest's documents: each lodge's stay from its own `BookingSummary` (so the
 * trip's numbers are each lodge's numbers), each third-party hotel, every payment (a whole trip payment as one row), and one total, paid and balance due.
 * Null for a reservation in no trip. Without prices (asked for, on a trip with a company at any stay) every amount is
 * left out, at every lodge. Trip settlement rows are left out: each pair cancels out across the trip. A cancelled stay keeps its charges, such as a cancellation fee. It writes nothing.
 * See docs/09-packages/04-cross-property-packages.md#trip-documents.
 */
class TripSummary
{
    public function __construct(private BookingSummary $bookingSummary, private AmountInWords $amountInWords) {}

    /**
     * @param  bool  $forPrint  True adds what the PDF prints: the amount columns, the totals block and the tax notes of every stay.
     */
    public function for(Property $property, Reservation $reservation, bool $withPrices = true, bool $forPrint = false): ?TripSummaryDocument
    {
        $own = $reservation->packageStay;

        if ($own === null) {
            return null;
        }

        $links = PackageStay::query()->where('package_group_id', $own->package_group_id)->with(['property', 'reservation'])->get();
        $showPrices = $withPrices || $links->every(fn (PackageStay $link): bool => $link->reservation->company_id === null);
        $property->loadMissing(['settings', 'bookingSummarySetting']);
        $taxColumns = $property->bookingSummarySetting->show_tax_columns;
        $parts = [];
        $payments = [];
        $taxNotes = [];
        $total = $paid = $billed = $amountToPay = BigDecimal::zero();

        foreach ($links as $link) {
            $stayProperty = $link->property_id === $property->id ? $property : $link->property;
            $stay = $link->reservation_id === $reservation->id ? $reservation : $link->reservation;
            $summary = $this->bookingSummary->for($stayProperty, $stay, forPrint: $forPrint, taxColumns: $taxColumns);
            $units = $stay->units()->get(['arrival_date', 'departure_date', 'status']);
            $live = $units->filter(fn ($unit): bool => $unit->status->holdsInventory());
            $dated = $live->isEmpty() ? $units : $live;
            $arrival = CarbonImmutable::parse($dated->min('arrival_date'));
            $departure = CarbonImmutable::parse($dated->max('departure_date'));

            $parts[] = new TripSummaryPart(
                name: $stayProperty->name,
                reference: $stay->reference,
                arrival: $arrival,
                departure: $departure,
                dates: DateRange::long($arrival, $departure),
                stamp: $summary->stamp,
                rooms: $summary->rooms,
                lines: $showPrices ? $summary->lines : null,
                total: $showPrices ? ($summary->total() ?? '0.00') : null,
                isThis: $stay->id === $reservation->id,
                isPartner: $link->role === PackageStayRole::Partner,
                isThirdParty: false,
                confirmationNumber: null,
                isCancelled: $stay->status === ReservationStatus::Cancelled,
            );

            if ($showPrices) {
                $payments = [...$payments, ...array_filter($summary->payments, fn (DocumentPayment $payment): bool => $payment->billing !== DocumentPayment::BILLING_TRIP_SETTLEMENT)];
                $taxNotes = [...$taxNotes, ...$summary->taxNotes];
                $total = $total->plus($summary->total() ?? '0');
                $paid = $paid->plus($summary->paid ?? '0');
                $billed = $billed->plus($summary->billed ?? '0');
                $amountToPay = $amountToPay->plus(BigDecimal::max(BigDecimal::zero(), BigDecimal::of($summary->balanceDue ?? '0')));
            }
        }

        foreach (PackageExternalLeg::query()->where('selling_reservation_id', $own->selling_reservation_id)->get() as $hotel) {
            $arrival = CarbonImmutable::parse($hotel->arrival_date->toDateString());
            $departure = CarbonImmutable::parse($hotel->departure_date->toDateString());
            $parts[] = new TripSummaryPart(
                name: $hotel->hotel_name,
                reference: null,
                arrival: $arrival,
                departure: $departure,
                dates: DateRange::long($arrival, $departure),
                stamp: null,
                rooms: [],
                lines: null,
                total: null,
                isThis: false,
                isPartner: false,
                isThirdParty: true,
                confirmationNumber: $hotel->confirmation_number,
            );
        }

        usort($parts, fn (TripSummaryPart $a, TripSummaryPart $b): int => [$a->arrival, $a->isThirdParty] <=> [$b->arrival, $b->isThirdParty]);
        usort($payments, fn ($a, $b): int => $a->date <=> $b->date);
        $payments = DocumentPayment::mergeTripShares($payments);
        $balance = $total->minus($paid)->minus($billed)->toScale(2);
        $charged = array_values(array_filter(array_map(fn (TripSummaryPart $part): ?DocumentLineGroups => $part->hasCharges() ? $part->lines : null, $parts)));

        $unlisted = array_values(array_filter(array_map(fn (TripSummaryPart $part): ?DocumentLineGroups => $part->hasCharges() ? null : $part->lines, $parts)));

        return new TripSummaryDocument(
            parts: $parts,
            showPrices: $showPrices,
            payments: $showPrices ? $payments : [],
            total: $showPrices ? (string) $total->toScale(2) : null,
            paid: $showPrices ? (string) $paid->toScale(2) : null,
            billed: $showPrices ? (string) $billed->toScale(2) : null,
            balanceDue: $showPrices ? (string) $balance : null,
            balanceInWords: $showPrices && $property->bookingSummarySetting->show_amount_in_words ? $this->amountInWords->for((string) $balance, $property->settings->currency) : null,
            taxNotes: array_values(array_unique($taxNotes)),
            stay: $this->stay($parts),
            amountToPay: $showPrices ? (string) $amountToPay->toScale(2) : null,
            totals: $forPrint && $charged !== [] ? DocumentTotals::of($charged, (string) $balance, $unlisted) : null,
        );
    }

    /**
     * The first arrival to the last departure of the stays that are not cancelled, or of every stay when all are.
     *
     * @param  list<TripSummaryPart>  $parts
     */
    private function stay(array $parts): string
    {
        $live = array_filter($parts, fn (TripSummaryPart $part): bool => ! $part->isCancelled) ?: $parts;

        if ($live === []) {
            return '';
        }

        $arrival = min(array_map(fn (TripSummaryPart $part): CarbonImmutable => $part->arrival, $live));
        $departure = max(array_map(fn (TripSummaryPart $part): CarbonImmutable => $part->departure, $live));
        $nights = (int) $arrival->diffInDays($departure);

        return DateRange::long($arrival, $departure).($nights === 0 ? '' : ', '.trans_choice(':count night|:count nights', $nights));
    }

    /**
     * Whether the reservation is in a trip with a live stay at another lodge or a third-party hotel, so its documents
     * print the whole trip.
     */
    public function hasOtherStays(Reservation $reservation): bool
    {
        $own = $reservation->packageStay;

        return $own !== null && (PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->whereKeyNot($own->id)
            ->whereHas('reservation', fn ($query) => $query->where('status', '<>', ReservationStatus::Cancelled))
            ->exists() || PackageExternalLeg::query()->where('selling_reservation_id', $own->selling_reservation_id)->exists());
    }
}
