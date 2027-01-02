<?php

namespace App\Services\Packages;

use App\Enums\EventStatus;
use App\Enums\FolioStatus;
use App\Enums\PackageStayRole;
use App\Enums\ReservationStatus;
use App\Models\Event;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\PackageExternalLeg;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Events\EventBookingSummary;
use App\Services\Folio\DateRange;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentPayment;
use App\Services\Folio\DocumentTotals;
use App\Services\Property\AmountInWords;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\BookingSummaryDocument;
use App\Services\Reservations\BookingSummaryRoom;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The whole trip of a reservation for the guest's documents: each lodge's stay from its own `BookingSummary` (so the
 * trip's numbers are each lodge's numbers), each day trip from its `EventBookingSummary`, each third-party hotel, every payment (a whole trip payment as one row), and one total, paid and balance due.
 * Null for a reservation in no trip. Without prices (asked for, on a trip with a company at any stay) every amount is
 * left out, at every lodge. Trip settlement rows are left out: each pair cancels out across the trip. A cancelled stay keeps its charges, such as a cancellation fee. It writes nothing.
 * See docs/09-packages/04-cross-property-packages.md#trip-documents.
 */
class TripSummary
{
    public function __construct(private BookingSummary $bookingSummary, private EventBookingSummary $eventBookingSummary, private AmountInWords $amountInWords) {}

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
        $summaries = [];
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
                balance: $showPrices ? ($summary->balanceDue ?? '0.00') : null,
                isOver: in_array($stay->status, [ReservationStatus::Completed, ReservationStatus::Cancelled], true),
            );

            $summaries[] = $summary;
        }

        foreach (Event::query()->where('trip_id', $own->package_group_id)->with(['property', 'payerGuest', 'payerCompany'])->orderBy('id')->get() as $dayTrip) {
            $lodge = $dayTrip->property_id === $property->id ? $property : $dayTrip->property;
            $summary = $this->eventBookingSummary->for($lodge, $dayTrip);
            $parts[] = $this->dayTripPart($lodge, $dayTrip, $summary, $showPrices);
            $summaries[] = $summary;
        }

        foreach ($showPrices ? $summaries : [] as $summary) {
            $payments = [...$payments, ...array_filter($summary->payments, fn (DocumentPayment $payment): bool => $payment->billing !== DocumentPayment::BILLING_TRIP_SETTLEMENT)];
            $taxNotes = [...$taxNotes, ...$summary->taxNotes];
            $total = $total->plus($summary->total() ?? '0');
            $paid = $paid->plus($summary->paid ?? '0');
            $billed = $billed->plus($summary->billed ?? '0');
            $amountToPay = $amountToPay->plus(BigDecimal::max(BigDecimal::zero(), BigDecimal::of($summary->balanceDue ?? '0')));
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

        usort($parts, fn (TripSummaryPart $a, TripSummaryPart $b): int => [$a->arrival, $a->tourName !== null, $a->isThirdParty] <=> [$b->arrival, $b->tourName !== null, $b->isThirdParty]);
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
     * A day trip: its lodge, its tour and session, and its charges. The party prints as a room's does.
     */
    private function dayTripPart(Property $lodge, Event $dayTrip, BookingSummaryDocument $summary, bool $showPrices): TripSummaryPart
    {
        $tours = $dayTrip->facilityBookings()->live()->with(['facility:id,name', 'tourRatePlan:id,name'])->ordered()->get();
        $arrival = CarbonImmutable::parse($dayTrip->starts_on->toDateString());
        $departure = CarbonImmutable::parse($dayTrip->ends_on->toDateString());

        return new TripSummaryPart(
            name: $lodge->name,
            reference: $dayTrip->number,
            arrival: $arrival,
            departure: $departure,
            dates: DateRange::long($arrival, $departure),
            stamp: $summary->stamp,
            rooms: array_values($tours->map(fn (FacilityBooking $tour): BookingSummaryRoom => new BookingSummaryRoom(
                dates: $tour->booking_date->format('j M'),
                name: $tour->tourRatePlan->name ?? $tour->facility->name,
                detail: $dayTrip->payerGuest->full_name ?? '',
                quantity: trans_choice(':count adult|:count adults', $tour->tour_adults ?? $tour->quantity - $tour->children).($tour->children > 0 ? ', '.trans_choice(':count child|:count children', $tour->children) : ''),
                note: $tour->facility->name.' · '.substr($tour->starts_at, 0, 5).'–'.substr($tour->ends_at, 0, 5),
            ))->all()),
            lines: $showPrices ? $summary->lines : null,
            total: $showPrices ? ($summary->total() ?? '0.00') : null,
            isThis: false,
            isPartner: false,
            isThirdParty: false,
            confirmationNumber: null,
            isCancelled: $dayTrip->status === EventStatus::Cancelled,
            tourName: $dayTrip->name,
            balance: $showPrices ? ($summary->balanceDue ?? '0.00') : null,
            isOver: in_array($dayTrip->status, [EventStatus::Completed, EventStatus::Cancelled], true),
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
     * Whether the reservation is in a trip with another live stay, a live day trip or a third-party hotel, so its documents
     * print the whole trip.
     */
    public function hasOtherStays(Reservation $reservation): bool
    {
        $own = $reservation->packageStay;

        return $own !== null && (PackageStay::query()
            ->where('package_group_id', $own->package_group_id)
            ->whereKeyNot($own->id)
            ->whereHas('reservation', fn ($query) => $query->where('status', '<>', ReservationStatus::Cancelled))
            ->exists()
            || Event::query()->where('trip_id', $own->package_group_id)->where('status', '<>', EventStatus::Cancelled)->exists()
            || PackageExternalLeg::query()->where('selling_reservation_id', $own->selling_reservation_id)->exists());
    }

    /**
     * Whether another booking of the trip has an open folio with money on it. The Trip card shows the trip's money then
     * too: when every other booking is cancelled, a payment waiting for its refund or an unpaid fee would not show anywhere here.
     */
    public function hasMoneyElsewhere(Reservation $reservation): bool
    {
        $own = $reservation->packageStay;

        return $own !== null && Folio::query()
            ->where(fn ($owner) => $owner
                ->whereIn('folios.reservation_id', PackageStay::query()->where('package_group_id', $own->package_group_id)->whereKeyNot($own->id)->select('reservation_id'))
                ->orWhereIn('folios.event_id', Event::query()->where('trip_id', $own->package_group_id)->select('id')))
            ->where('folios.status', FolioStatus::Open)
            ->join('folio_lines', 'folio_lines.folio_id', '=', 'folios.id')
            ->groupBy('folios.id')
            ->havingRaw('SUM(folio_lines.amount) <> 0')
            ->select('folios.id')
            ->exists();
    }
}
