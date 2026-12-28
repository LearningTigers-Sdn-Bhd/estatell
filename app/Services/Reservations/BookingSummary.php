<?php

namespace App\Services\Reservations;

use App\Data\Folio\FolioRowData;
use App\Enums\FolioStatus;
use App\Enums\ReservationStatus;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\UnitAddOn;
use App\Services\Catalogues\BankAccountLines;
use App\Services\Catalogues\TaxWaiverNotes;
use App\Services\Catalogues\UnknownNationalityTaxes;
use App\Services\Folio\DateRange;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Folio\DocumentLines;
use App\Services\Folio\DocumentRow;
use App\Services\Folio\FolioDocumentRows;
use App\Services\Folio\FolioPaymentRows;
use App\Services\Folio\ScheduledFolioRows;
use App\Services\Property\AmountInWords;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Works out the booking summary of one reservation: the info strip, the rooms, the charge rows (posted lines of every
 * folio that is not Voided, then the Scheduled rows), the payments, the balance due and the footer texts. The posted rows come from
 * `FolioDocumentRows` (without tax numbers), the Scheduled rows from `ScheduledFolioRows`. It does not use `FolioStatement`. It writes nothing. Without prices (only for a
 * reservation with a company) it leaves out every amount. See docs/12-reservations/08-booking-summary.md.
 */
class BookingSummary
{
    public function __construct(
        private ScheduledFolioRows $scheduledRows,
        private DocumentLines $documentLines,
        private FolioDocumentRows $documentRows,
        private FolioPaymentRows $paymentRows,
        private AmountInWords $amountInWords,
        private StayLabel $stayLabel,
        private BankAccountLines $bankAccountLines,
        private TaxWaiverNotes $taxWaiverNotes,
        private UnknownNationalityTaxes $unknownNationalityTaxes,
        private BillToLines $billToLines,
        private CancellationPolicyTexts $cancellationPolicyTexts,
    ) {}

    /**
     * @param  bool  $withPrices  False asks for the print without prices. A reservation with no company ignores it.
     * @param  bool  $forPrint  True adds the bank accounts and the tax notes the PDF prints. The reservation page reads only the money, so it
     *                          leaves this off and runs no extra query.
     */
    public function for(Property $property, Reservation $reservation, bool $withPrices = true, bool $forPrint = false): BookingSummaryDocument
    {
        $property->loadMissing(['settings', 'printSetting', 'bookingSummarySetting']);
        $reservation->loadMissing(['booker', 'company']);
        $settings = $property->bookingSummarySetting;
        $timeZone = $property->settings->time_zone;
        $showPrices = $withPrices || $reservation->company_id === null;

        $units = $reservation->units()->with(['roomType', 'ratePlan', 'guests.guest', 'dayUse'])->orderBy('id')->get();
        $places = $this->documentRows->places($property, $units);
        $live = $units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory());
        $dated = $live->isEmpty() ? $units : $live;
        $from = $dated->isEmpty() ? null : CarbonImmutable::parse($dated->min(fn (ReservationUnit $unit): string => $unit->arrival_date->toDateString()));
        $to = $dated->isEmpty() ? null : CarbonImmutable::parse($dated->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString()));

        $lines = null;
        $blocks = [];
        $payments = [];
        $paid = $billed = $balance = $words = null;

        if ($showPrices) {
            $folios = $this->folios($property, $reservation);
            $blocks = [
                ...$this->scheduledRows->forReservation($property, $reservation, []),
                ...$this->scheduledRows->forFacilityBookings($property, array_values($folios->where('status', FolioStatus::Open)->modelKeys())),
            ];
            $lines = $this->documentLines->group($this->rows($property, $folios, $blocks, $units, $places), DocumentLineOptions::forBookingSummary($settings));
            [$payments, $paid, $billed] = $this->paymentRows->for($property, $folios, $reservation->company?->name);

            if ($lines->groups !== [] || $lines->taxes !== [] || $payments !== []) {
                $balance = (string) BigDecimal::of($lines->total)->minus($paid)->minus($billed)->toScale(2);
                $words = $settings->show_amount_in_words ? $this->amountInWords->for($balance, $property->settings->currency) : null;
            }
        }

        return new BookingSummaryDocument(
            title: $settings->title->label(),
            reference: $reservation->reference,
            asAt: now()->setTimezone($timeZone),
            currency: $property->settings->currency,
            stamp: $this->stamp($reservation, $units),
            showPrices: $showPrices,
            strip: $this->strip($reservation, $dated, $from, $to, $timeZone, $this->stayLabel->forUnits($dated), $this->billToLines->for($reservation->company, $reservation->booker, $settings)),
            rooms: array_values($units->map(fn (ReservationUnit $unit): string => $this->roomLine($unit, $places[$unit->id]['place'], $from, $to, $showPrices))->all()),
            lines: $lines,
            payments: $payments,
            paid: $paid,
            billed: $billed,
            balanceDue: $balance,
            balanceInWords: $words,
            cancellationPolicy: $settings->show_cancellation_policy ? $this->cancellationPolicyTexts->for($property, $property->settings->default_locale) : [],
            paymentDetails: $showPrices && $settings->show_payment_details && filled($property->printSetting->bank_details) ? $property->printSetting->bank_details : null,
            bankAccounts: $showPrices && $settings->show_payment_details && $forPrint ? $this->bankAccountLines->for($property) : [],
            taxNotes: $showPrices && $forPrint ? [...$this->taxWaiverNotes->for($units), ...$this->unknownNationalityTaxes->notes($blocks)] : [],
        );
    }

    /**
     * CANCELLED for a cancelled reservation, NO-SHOW when every unit is a no-show, else none.
     *
     * @param  EloquentCollection<int, ReservationUnit>  $units
     */
    private function stamp(Reservation $reservation, Collection $units): ?string
    {
        if ($reservation->status === ReservationStatus::Cancelled) {
            return __('CANCELLED');
        }

        return $units->isNotEmpty() && $units->every(fn (ReservationUnit $unit): bool => $unit->status === UnitStatus::NoShow) ? __('NO-SHOW') : null;
    }

    /**
     * @param  EloquentCollection<int, Folio>  $folios
     * @param  list<array{unit: int, date: string, rows: list<FolioRowData>, ...}>  $blocks  The Scheduled blocks.
     * @param  EloquentCollection<int, ReservationUnit>  $units
     * @param  array<int, array{place: ?string, room: string, heading: string, summary: string}>  $places
     * @return list<DocumentRow>
     */
    private function rows(Property $property, Collection $folios, array $blocks, Collection $units, array $places): array
    {
        $lines = FolioLine::query()->whereIn('folio_id', $folios->modelKeys())->orderBy('posting_date')->orderBy('id')->get();
        $addOns = UnitAddOn::query()->whereIn('reservation_unit_id', $units->modelKeys())->with('chargeItem')->get()->keyBy('id');
        $order = array_flip($units->modelKeys());
        $entries = [];

        foreach ($this->documentRows->for($property, $lines, $units, $places, false) as $row) {
            $entries[] = ['sort' => [$order[$row->unitId] ?? PHP_INT_MAX, $row->date->toDateString(), 0, count($entries)], 'row' => $row];
        }

        foreach ($blocks as $block) {
            $head = $block['rows'][0]->key;
            $nightly = str_starts_with($head, 'night:') || (str_starts_with($head, 'addon:') && FolioDocumentRows::isNightlyAddOn($addOns->get((int) substr($head, 6))));

            foreach ($block['rows'] as $row) {
                $unitId = $block['unit'] === 0 ? null : $block['unit'];
                $entries[] = [
                    'sort' => [$unitId === null ? PHP_INT_MAX : ($order[$unitId] ?? PHP_INT_MAX), $block['date'], 1, count($entries)],
                    'row' => new DocumentRow(
                        $row->kind ?? TransactionKind::Charge,
                        $row->description,
                        CarbonImmutable::parse($block['date']),
                        1,
                        $row->amount,
                        $row->amount,
                        $unitId,
                        $places[$unitId]['heading'] ?? null,
                        nightly: $nightly,
                        room: $places[$unitId]['room'] ?? null,
                        unitSummary: $places[$unitId]['summary'] ?? null,
                    ),
                ];
            }
        }

        usort($entries, fn (array $a, array $b): int => $a['sort'] <=> $b['sort']);

        return array_map(fn (array $entry): DocumentRow => $entry['row'], $entries);
    }

    /**
     * @return EloquentCollection<int, Folio>
     */
    private function folios(Property $property, Reservation $reservation): Collection
    {
        return Folio::query()
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('status', '!=', FolioStatus::Voided)
            ->with('payerCompany:id,name')
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  EloquentCollection<int, ReservationUnit>  $units  The live units, or every unit when none is live.
     * @param  list<string>  $billToLines  Printed under the payer's name.
     * @return list<array{label: string, value: string, lines: list<string>}>
     */
    private function strip(Reservation $reservation, Collection $units, ?CarbonImmutable $from, ?CarbonImmutable $to, string $timeZone, ?string $dayUseLabel, array $billToLines): array
    {
        $cells = [
            [__('Bill to'), $reservation->company->name ?? $reservation->booker->full_name, $billToLines],
            [__('Guest'), $reservation->company === null ? '' : $this->guestNames($units)],
            [__('Stay'), $from === null || $to === null ? '' : ($dayUseLabel !== null ? $from->format('d M Y').' · '.$dayUseLabel : DateRange::long($from, $to).' · '.trans_choice(':count night|:count nights', (int) $from->diffInDays($to)))],
            [__('Booked on'), $reservation->created_at->setTimezone($timeZone)->format('d M Y')],
            [__('Your ref'), trim((string) $reservation->external_reference)],
        ];

        return array_values(array_map(
            fn (array $cell): array => ['label' => $cell[0], 'value' => $cell[1], 'lines' => $cell[2] ?? []],
            array_filter($cells, fn (array $cell): bool => filled($cell[1])),
        ));
    }

    /**
     * Who stays, for a proforma a company pays: the main guest of the first unit that has one, then how many other
     * guests are named ("Anna Weber +2 more"). A guest in two units counts once. Empty when no unit has a guest: the
     * booker may be the company's own staff, so it is never used here.
     *
     * @param  EloquentCollection<int, ReservationUnit>  $units
     */
    private function guestNames(Collection $units): string
    {
        $guests = $units
            ->flatMap(fn (ReservationUnit $unit): Collection => $unit->guests->sortByDesc('is_primary')->values())
            ->unique('guest_id');
        $first = (string) $guests->first()?->guest?->full_name;

        return $guests->count() > 1 ? __(':name +:count more', ['name' => $first, 'count' => $guests->count() - 1]) : $first;
    }

    private function roomLine(ReservationUnit $unit, ?string $place, ?CarbonImmutable $from, ?CarbonImmutable $to, bool $showPrices): string
    {
        $guests = array_filter([
            $unit->guests->firstWhere('is_primary', true)?->guest?->full_name,
            trans_choice(':count adult|:count adults', $unit->adults).($unit->children > 0 ? ', '.trans_choice(':count child|:count children', $unit->children) : ''),
        ], filled(...));
        $dates = $from !== null && $to !== null && ! ($unit->arrival_date->isSameDay($from) && $unit->departure_date->isSameDay($to))
            ? DateRange::long(CarbonImmutable::parse($unit->arrival_date->toDateString()), CarbonImmutable::parse($unit->departure_date->toDateString()))
            : null;

        return implode(' · ', array_filter([$place, $unit->roomType->name, $showPrices ? $this->stayLabel->planForUnit($unit) : null, implode(', ', $guests), $dates, $unit->status->holdsInventory() ? null : $unit->status->label()], filled(...)));
    }
}
