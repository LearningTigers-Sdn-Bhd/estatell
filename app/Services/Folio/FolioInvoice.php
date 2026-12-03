<?php

namespace App\Services\Folio;

use App\Models\Company;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\ReservationUnit;
use App\Services\Catalogues\TaxWaiverNotes;
use App\Services\CityLedger\CompanyBillTo;
use App\Services\Guests\CountryOptions;
use App\Services\Property\AmountInWords;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Works out the invoice of one Closed folio: the number and close date, the info strip with Bill to, the Rooms block,
 * the posted lines through the shared grouper (no Scheduled rows, the folio is closed), the lines copied from the old system in an
 * Old system block of their own with a subtotal,, the payments and the balance. It
 * prints the folio's lines as they are now and stores nothing. The route refuses a folio that is not Closed.
 * See docs/13-folio/06-folio-invoice.md.
 */
class FolioInvoice
{
    public function __construct(
        private FolioDocumentRows $documentRows,
        private FolioPaymentRows $paymentRows,
        private DocumentLines $documentLines,
        private CompanyBillTo $companyBillTo,
        private CountryOptions $countryOptions,
        private AmountInWords $amountInWords,
        private TaxWaiverNotes $taxWaiverNotes,
    ) {}

    public function for(Folio $folio): FolioInvoiceDocument
    {
        $folio->loadMissing(['property.settings', 'property.printSetting', 'reservation.booker', 'reservation.company', 'event', 'payerGuest', 'payerCompany']);
        $property = $folio->property;
        $reservation = $folio->reservation;
        $settings = $property->printSetting;
        $timeZone = $property->settings->time_zone;
        $currency = $property->settings->currency;

        $units = $reservation === null ? new EloquentCollection : $reservation->units()->with(['roomType', 'guests.guest'])->orderBy('id')->get();
        $places = $this->documentRows->places($property, $units);
        $lines = $folio->lines()->orderBy('service_date')->orderBy('id')->get();
        $oldRows = $this->documentRows->for($property, $lines->where('migrated', true), $units, $places);
        $rows = $this->documentRows->for($property, $lines->where('migrated', false), $units, $places);
        $options = DocumentLineOptions::forInvoices($settings);
        $groups = $this->documentLines->group($rows, $options);
        $old = $oldRows === [] ? null : $this->documentLines->group($oldRows, $options);
        $onFolio = $this->documentRows->unitsOnFolio($folio, [...$oldRows, ...$rows], $units);
        $total = BigDecimal::of($groups->total)->plus($old->total ?? '0');

        [$payments, $paid, $billed] = $this->paymentRows->for($property, collect([$folio->id => $folio]), $reservation === null ? $folio->payerCompany?->name : $reservation->company?->name);
        $balance = (string) $total->minus($paid)->minus($billed)->toScale(2);

        return new FolioInvoiceDocument(
            invoiceNumber: (string) $folio->invoice_number,
            closedOn: ($folio->closed_at ?? now())->setTimezone($timeZone)->toImmutable(),
            currency: $currency,
            strip: $this->strip($folio, $onFolio),
            rooms: $settings->show_unit_on_lines ? [] : $this->documentRows->roomLines($onFolio, $places),
            lines: $groups,
            payments: $payments,
            paid: $paid,
            billed: $billed,
            balance: $balance,
            totalInWords: $settings->show_amount_in_words && ($groups->groups !== [] || $old !== null) ? $this->amountInWords->for((string) $total->toScale(2), $currency) : null,
            showSignatureLines: $settings->show_signature_lines,
            oldSystem: $old,
            oldTitle: $old === null ? null : (filled($folio->legacy_number) ? __('Old system · folio :number', ['number' => $folio->legacy_number]) : __('Old system')),
            total: (string) $total->toScale(2),
            taxNotes: $this->taxWaiverNotes->for($onFolio),
        );
    }

    /**
     * Bill to, Stay, Reservation and Your ref (an event folio: Bill to, Event, Dates and Event no.), the cells that have a value.
     *
     * @param  EloquentCollection<int, ReservationUnit>  $onFolio
     * @return list<array{label: string, lines: list<string>}>
     */
    private function strip(Folio $folio, Collection $onFolio): array
    {
        $reservation = $folio->reservation;

        if ($reservation === null) {
            $event = $folio->event;
            $cells = [
                [__('Bill to'), $this->billTo($folio)],
                [__('Event'), [(string) $event?->name]],
                [__('Dates'), [$event === null ? '' : DateRange::long($event->starts_on, $event->ends_on)]],
                [__('Event no.'), [(string) $event?->number]],
            ];
        } else {
            $dated = $onFolio->isEmpty() ? $reservation->units : $onFolio;
            $from = $dated->isEmpty() ? null : CarbonImmutable::parse($dated->min(fn (ReservationUnit $unit): string => $unit->arrival_date->toDateString()));
            $to = $dated->isEmpty() ? null : CarbonImmutable::parse($dated->max(fn (ReservationUnit $unit): string => $unit->departure_date->toDateString()));
            $stay = $from === null || $to === null ? '' : DateRange::long($from, $to).' · '.trans_choice(':count night|:count nights', (int) $from->diffInDays($to));
            $cells = [
                [__('Bill to'), $this->billTo($folio)],
                [__('Stay'), [$stay]],
                [__('Reservation'), [$reservation->reference]],
                [__('Your ref'), [trim((string) $reservation->external_reference)]],
            ];
        }

        $strip = [];

        foreach ($cells as [$label, $lines]) {
            $lines = array_values(array_filter($lines, filled(...)));

            if ($lines !== []) {
                $strip[] = ['label' => $label, 'lines' => $lines];
            }
        }

        return $strip;
    }

    /**
     * The payer company (name, its numbers and billing address), else the payer guest (name and address), else the booker.
     * Only the parts that are set.
     *
     * @return list<string>
     */
    private function billTo(Folio $folio): array
    {
        if ($folio->payerCompany instanceof Company) {
            return [$folio->payerCompany->name, ...$this->companyBillTo->lines($folio->payerCompany)];
        }

        $guest = $folio->payerGuest ?? $folio->reservation?->booker;

        return $guest === null ? [] : $this->guestLines($guest);
    }

    /**
     * @return list<string>
     */
    private function guestLines(Guest $guest): array
    {
        $address = array_values(array_filter([
            $guest->address_line1,
            $guest->address_line2,
            trim(($guest->postal_code ?? '').' '.($guest->city ?? '').' '.($guest->state ?? '')),
        ], filled(...)));

        return array_values(array_filter([
            $guest->full_name,
            ...$address,
            $address === [] ? null : $this->countryOptions->name($guest->country_code),
        ], filled(...)));
    }
}
