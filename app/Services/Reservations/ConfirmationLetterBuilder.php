<?php

namespace App\Services\Reservations;

use App\Enums\ConfirmationLetterBlock;
use App\Enums\ConfirmationLetterSection;
use App\Enums\Locale;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPlaceholder;
use App\Models\ConfirmationLetterBlockSetting;
use App\Models\Property;
use App\Models\RatePlanInclusion;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Catalogues\BankAccountLines;
use App\Services\Folio\DateRange;
use App\Services\Guests\GuestBillTo;
use App\Services\Packages\TripSummary;
use App\Services\Packages\TripSummaryPart;
use App\Services\Registration\TermsRenderer;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Builds the confirmation letter of a reservation, or a sample one for the settings page. The labels follow the app
 * locale, so the caller sets it to the letter's locale first (`ConfirmationLetterPdf` does). The money comes from
 * `BookingSummary`, so the letter and the booking summary agree. A reservation in a trip with another stay prints the
 * whole trip (`TripSummary`): Your trip lists every stay, and the total, deposit and balance are the trip's. A trip with
 * a company at any stay prints no prices. It writes nothing.
 * See docs/12-reservations/17-confirmation-letter.md.
 *
 * @phpstan-type Room array{name: string, guests: string, mainGuest: ?string, plan: string, inclusions: list<string>, dates: ?string}
 * @phpstan-type Facts array{recipient: list<string>, guestName: string, reference: string, arrival: CarbonImmutable, departure: CarbonImmutable, dayUse: ?string, rooms: list<Room>, externalReference: ?string, trip: ?list<string>, total: ?string, paid: ?string, balanceDue: ?string, showPrices: bool, hidden: list<ConfirmationLetterBlock>}
 */
class ConfirmationLetterBuilder
{
    private const BOOKING_DETAILS_LINE = '/^[ \t]*\{\{\s*booking_details\s*\}\}[ \t]*$/m';

    public function __construct(
        private BookingSummary $bookingSummary,
        private TermsRenderer $renderer,
        private StayLabel $stayLabel,
        private GuestBillTo $guestBillTo,
        private CancellationPolicyTexts $cancellationPolicyTexts,
        private BankAccountLines $bankAccountLines,
        private TripSummary $tripSummary,
    ) {}

    /**
     * The booking's letter. With `$withEditSwitches` off, the blocks that the booking's switches hide stay
     * in, so the preview sheet can show and hide them as the switches move.
     */
    public function for(Property $property, Reservation $reservation, ResolvedLetter $letter, bool $withEditSwitches = true): ConfirmationLetterDocument
    {
        $facts = $this->facts($property, $reservation, $letter, withMoney: true);

        if ($withEditSwitches && $letter->edit !== null) {
            $facts['hidden'] = [
                ...($letter->edit->show_recipient ? [] : [ConfirmationLetterBlock::Recipient]),
                ...($letter->edit->show_prices ? [] : ConfirmationLetterBlock::switchedByPrices()),
                ...($letter->edit->show_cancellation_policy ? [] : [ConfirmationLetterBlock::CancellationPolicy]),
                ...($letter->edit->show_payment_details ? [] : [ConfirmationLetterBlock::PaymentDetails]),
            ];
        }

        return $this->build($property, $letter->locale, $letter->body, $facts);
    }

    /**
     * The placeholder values of the booking's letter, keyed by placeholder name, for the preview sheet: the browser
     * fills the text as staff type. The labels follow the app locale, as in `for()`.
     *
     * @return array<string, string>
     */
    public function placeholderValues(Property $property, Reservation $reservation, ResolvedLetter $letter): array
    {
        return $this->values($property, $letter->locale, $this->facts($property, $reservation, $letter, withMoney: false));
    }

    /**
     * @return Facts
     */
    private function facts(Property $property, Reservation $reservation, ResolvedLetter $letter, bool $withMoney): array
    {
        $reservation->loadMissing('booker');
        $units = $letter->units;
        $trip = $this->tripSummary->hasOtherStays($reservation) ? $this->tripSummary->for($property, $reservation, withPrices: false) : null;
        $showPrices = $trip->showPrices ?? $reservation->company_id === null;
        $summary = $showPrices && $withMoney && $trip === null ? $this->bookingSummary->for($property, $reservation) : null;
        $arrival = CarbonImmutable::parse($units->min(fn (ReservationUnit $unit): string => $unit->arrival_date->toDateString()));
        $departure = CarbonImmutable::parse($units->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString()));
        $booker = $reservation->booker;

        return [
            'recipient' => $booker === null ? [] : [$booker->full_name, ...$this->guestBillTo->addressLines($booker)],
            'guestName' => $booker->full_name ?? '',
            'reference' => $reservation->reference,
            'arrival' => $arrival,
            'departure' => $departure,
            'dayUse' => $this->withoutDots($this->stayLabel->forUnits($units)),
            'rooms' => array_values($units->map(fn (ReservationUnit $unit): array => $this->room($unit, $arrival, $departure))->all()),
            'externalReference' => trim((string) $reservation->external_reference) ?: null,
            'trip' => $trip === null ? null : array_map(fn (TripSummaryPart $part): string => $this->tripLine($property, $part, $trip->showPrices), $trip->parts),
            'total' => $trip !== null ? ($withMoney ? $trip->total : null) : $summary?->total(),
            'paid' => $trip !== null ? ($withMoney && $trip->paid !== null ? (string) BigDecimal::of($trip->paid)->plus($trip->billed ?? '0')->toScale(2) : null) : $summary?->paid,
            'balanceDue' => $trip !== null ? ($withMoney ? $trip->balanceDue : null) : $summary?->balanceDue,
            'showPrices' => $showPrices,
            'hidden' => [],
        ];
    }

    /**
     * A letter with sample booking details, the property's own default letter text, layout, policies and bank
     * accounts. The same sample as the Layout tab preview.
     */
    public function sample(Property $property, Locale $locale): ConfirmationLetterDocument
    {
        $document = $property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('is_default', true)->first();
        $text = $document?->versions()->forLocale($locale)->orderByDesc('version')->first()
            ?? $document?->versions()->orderByDesc('version')->first();
        $arrival = CarbonImmutable::now($property->settings->time_zone)->startOfDay()->addDays(10);

        return $this->build($property, $locale, $text?->body, [
            'recipient' => ['Tan Wei Ming', '12 Jalan Bunga', '88000 Kota Kinabalu', 'Malaysia'],
            'guestName' => 'Tan Wei Ming',
            'reference' => 'WA1-0142',
            'arrival' => $arrival,
            'departure' => $arrival->addDays(3),
            'dayUse' => null,
            'rooms' => [['name' => 'Deluxe King', 'guests' => trans_choice(':count adult|:count adults', 2), 'mainGuest' => 'Tan Wei Ming', 'plan' => 'Bed and breakfast', 'inclusions' => ['Breakfast'], 'dates' => null]],
            'externalReference' => 'BK-559812',
            'trip' => null,
            'total' => '2004.00',
            'paid' => '500.00',
            'balanceDue' => '1504.00',
            'showPrices' => true,
            'hidden' => [],
        ]);
    }

    /**
     * @param  Facts  $facts
     */
    private function build(Property $property, Locale $locale, ?string $body, array $facts): ConfirmationLetterDocument
    {
        $property->loadMissing(['settings', 'printSetting', 'confirmationLetterSetting', 'confirmationLetterBlocks']);
        $title = $property->confirmationLetterSetting->title;
        $visible = array_values($property->confirmationLetterBlocks
            ->sortBy('position')
            ->filter(fn (ConfirmationLetterBlockSetting $row): bool => $row->visible
                && ($facts['showPrices'] || ! $row->block->isPrice())
                && ! in_array($row->block, $facts['hidden'], true))
            ->map(fn (ConfirmationLetterBlockSetting $row): ConfirmationLetterBlock => $row->block)
            ->all());
        [$before, $after] = $this->text($property, $locale, $body ?? TermsPlaceholder::BookingDetails->token(), $facts);

        return new ConfirmationLetterDocument(
            title: $title->label(),
            fileName: $title->fileName($facts['reference']),
            reference: $facts['reference'],
            date: CarbonImmutable::now($property->settings->time_zone),
            locale: $locale,
            recipient: in_array(ConfirmationLetterBlock::Recipient, $visible, true) ? $facts['recipient'] : [],
            textBefore: $before,
            textAfter: $after,
            bookingRows: $this->bookingRows($property, $locale, $visible, $facts),
            footer: $this->footer($property, $locale, $visible),
        );
    }

    /**
     * The letter text, filled and rendered, split at the `{{booking_details}}` line. The values print as typed: a
     * guest's name is never read as markdown.
     *
     * @param  Facts  $facts
     * @return array{0: string, 1: string}
     */
    private function text(Property $property, Locale $locale, string $body, array $facts): array
    {
        $values = array_map($this->plainMarkdown(...), $this->values($property, $locale, $facts));
        $parts = preg_split(self::BOOKING_DETAILS_LINE, $body, 2) ?: [$body];

        return [
            trim($parts[0]) === '' ? '' : $this->renderer->render($parts[0], $values)['html'],
            trim($parts[1] ?? '') === '' ? '' : $this->renderer->render($parts[1], $values)['html'],
        ];
    }

    /**
     * @param  Facts  $facts
     * @return array<string, string>
     */
    private function values(Property $property, Locale $locale, array $facts): array
    {
        return $this->renderer->valuesFor($property, TermsDocumentKind::ConfirmationLetter) + [
            TermsPlaceholder::GuestName->value => $facts['guestName'],
            TermsPlaceholder::Reference->value => $facts['reference'],
            TermsPlaceholder::ArrivalDate->value => $this->date($facts['arrival'], $locale, 'l, j F Y'),
            TermsPlaceholder::DepartureDate->value => $this->date($facts['departure'], $locale, 'l, j F Y'),
            TermsPlaceholder::Nights->value => (string) (int) $facts['arrival']->diffInDays($facts['departure']),
        ];
    }

    /**
     * @param  list<ConfirmationLetterBlock>  $visible
     * @param  Facts  $facts
     * @return list<array{block: string, label: string, lines: list<string>}>
     */
    private function bookingRows(Property $property, Locale $locale, array $visible, array $facts): array
    {
        $shows = fn (ConfirmationLetterBlock $block): bool => in_array($block, $visible, true);
        $currency = $property->settings->currency->getCurrencyCode();
        $money = fn (?string $amount): ?string => $amount === null ? null : $currency.' '.number_format((float) $amount, 2);
        $rows = [];

        foreach ($visible as $block) {
            if ($block->section() !== ConfirmationLetterSection::Booking || $block->parent() !== null) {
                continue;
            }

            $blockRows = match ($block) {
                ConfirmationLetterBlock::StayDates => $this->stayRows($property, $locale, $facts, $shows(ConfirmationLetterBlock::CheckInOutTimes)),
                ConfirmationLetterBlock::Rooms => $this->roomRows($visible, $facts['rooms']),
                ConfirmationLetterBlock::ExternalReference => [[$block, __('Your ref'), [$facts['externalReference']]]],
                ConfirmationLetterBlock::Itinerary => $facts['trip'] === null ? [] : [[$block, __('Your trip'), $facts['trip']]],
                ConfirmationLetterBlock::TotalPrice => [[$block, $facts['trip'] === null ? __('Total') : __('Trip total'), [$money($facts['total'])]]],
                ConfirmationLetterBlock::DepositPaid => [[$block, __('Deposit paid'), [$money($facts['paid'])]]],
                ConfirmationLetterBlock::BalanceDue => [[$block, __('Balance due'), [$money($facts['balanceDue'])]]],
                default => [],
            };

            foreach ($blockRows as [$rowBlock, $label, $lines]) {
                $rows[] = ['block' => $rowBlock->value, 'label' => $label, 'lines' => array_values(array_filter($lines, filled(...)))];
            }
        }

        return array_values(array_filter(
            $rows,
            fn (array $row): bool => $row['lines'] !== [],
        ));
    }

    /**
     * @param  Facts  $facts
     * @return list<array{0: ConfirmationLetterBlock, 1: string, 2: list<string|null>}>
     */
    private function stayRows(Property $property, Locale $locale, array $facts, bool $withTimes): array
    {
        $settings = $property->settings;
        $block = ConfirmationLetterBlock::StayDates;
        $arrival = $this->date($facts['arrival'], $locale, 'l, j F Y');

        if ($facts['dayUse'] !== null) {
            return [
                [$block, __('Date'), [$arrival]],
                [$block, __('Length of stay'), [$facts['dayUse']]],
            ];
        }

        $nights = trans_choice(':count night|:count nights', (int) $facts['arrival']->diffInDays($facts['departure']));
        $departure = $this->date($facts['departure'], $locale, 'l, j F Y');

        return [
            [$block, __('Arrival'), [$withTimes ? __(':date, from :time', ['date' => $arrival, 'time' => Carbon::parse($settings->check_in_time)->format('H:i')]) : $arrival]],
            [$block, __('Departure'), [$withTimes ? __(':date, by :time', ['date' => $departure, 'time' => Carbon::parse($settings->check_out_time)->format('H:i')]) : $departure]],
            [$block, __('Length of stay'), [$nights]],
        ];
    }

    /**
     * One line per room, then the rate plan and what it includes. A fact that differs between the rooms goes on the
     * room lines instead.
     *
     * @param  list<ConfirmationLetterBlock>  $visible
     * @param  list<Room>  $rooms
     * @return list<array{0: ConfirmationLetterBlock, 1: string, 2: list<string|null>}>
     */
    private function roomRows(array $visible, array $rooms): array
    {
        $shows = fn (ConfirmationLetterBlock $block): bool => in_array($block, $visible, true);
        $included = fn (array $room): string => implode(', ', $room['inclusions']);
        $withPlan = $shows(ConfirmationLetterBlock::RatePlan);
        $withInclusions = $shows(ConfirmationLetterBlock::Inclusions);
        $samePlan = count(array_unique(array_column($rooms, 'plan'))) === 1;
        $sameInclusions = count(array_unique(array_map($included, $rooms))) === 1;

        $lines = array_map(fn (array $room): string => implode(', ', array_filter([
            $room['name'],
            $room['guests'].($shows(ConfirmationLetterBlock::MainGuest) && filled($room['mainGuest']) ? " ({$room['mainGuest']})" : ''),
            $withPlan && ! $samePlan ? $room['plan'] : null,
            $withInclusions && ! $sameInclusions && $room['inclusions'] !== [] ? __(':items included', ['items' => $included($room)]) : null,
            $room['dates'],
        ], filled(...))), $rooms);

        return [
            [ConfirmationLetterBlock::Rooms, __('Rooms'), $lines],
            ...($withPlan && $samePlan ? [[ConfirmationLetterBlock::RatePlan, __('Rate plan'), [$rooms[0]['plan']]]] : []),
            ...($withInclusions && $sameInclusions ? [[ConfirmationLetterBlock::Inclusions, __('Included'), [$included($rooms[0])]]] : []),
        ];
    }

    /**
     * @param  list<ConfirmationLetterBlock>  $visible
     * @return list<array{block: string, heading: string, lines: list<string>}>
     */
    private function footer(Property $property, Locale $locale, array $visible): array
    {
        $footer = [];

        foreach ($visible as $block) {
            $lines = match ($block) {
                ConfirmationLetterBlock::CancellationPolicy => $this->cancellationPolicyTexts->for($property, $locale),
                ConfirmationLetterBlock::PaymentDetails => [
                    ...$this->bankAccountLines->for($property, ', '),
                    ...(filled($property->printSetting?->bank_details) ? [(string) $property->printSetting->bank_details] : []),
                ],
                default => [],
            };

            if ($lines !== []) {
                $footer[] = ['block' => $block->value, 'heading' => $block->label(), 'lines' => $lines];
            }
        }

        return $footer;
    }

    /**
     * @return Room
     */
    private function room(ReservationUnit $unit, CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $counts = trans_choice(':count adult|:count adults', $unit->adults).($unit->children > 0 ? ', '.trans_choice(':count child|:count children', $unit->children) : '');
        $ownDates = ! ($unit->arrival_date->isSameDay($arrival) && $unit->departure_date->isSameDay($departure));

        return [
            'name' => $unit->roomType->name,
            'guests' => $counts,
            'mainGuest' => $unit->guests->firstWhere('is_primary', true)?->guest?->full_name,
            'plan' => $this->stayLabel->planForUnit($unit),
            'inclusions' => array_values($unit->ratePlan->inclusions->sortBy('position')
                ->map(fn (RatePlanInclusion $inclusion): string => $inclusion->chargeItem->name)
                ->unique()->values()->all()),
            'dates' => $ownDates ? DateRange::long(CarbonImmutable::parse($unit->arrival_date->toDateString()), CarbonImmutable::parse($unit->departure_date->toDateString())) : null,
        ];
    }

    /**
     * One stay or day trip of Your trip: the lodge, its dates and nights (or the tour), the reference or the hotel's confirmation number, and,
     * with prices, its price ("in the package" for a partner stay of a package).
     */
    private function tripLine(Property $property, TripSummaryPart $part, bool $showPrices): string
    {
        $currency = $property->settings->currency->getCurrencyCode();
        $price = match (true) {
            ! $showPrices || $part->isThirdParty => null,
            $part->isPartner => __('in the package'),
            default => $currency.' '.number_format((float) $part->total, 2),
        };

        return implode(', ', array_filter([
            $part->name,
            $part->dates,
            $part->tourName ?? trans_choice(':count night|:count nights', $part->nights()),
            $part->reference ?? ($part->confirmationNumber !== null ? __('conf. :number', ['number' => $part->confirmationNumber]) : null),
            $part->stamp,
            $price,
        ], filled(...)));
    }

    /** One line with every ASCII punctuation mark escaped, so markdown prints the text as it is. */
    private function plainMarkdown(string $value): string
    {
        return preg_replace('/[!-\/:-@\[-`{-~]/', '\\\\$0', Str::squish($value)) ?? '';
    }

    /** The shared labels separate with a middle dot, which is too informal for a letter. */
    private function withoutDots(?string $label): ?string
    {
        return $label === null ? null : str_replace(' · ', ', ', $label);
    }

    private function date(CarbonImmutable $date, Locale $locale, string $format): string
    {
        return $date->settings(['locale' => $locale->value])->translatedFormat($format);
    }
}
