<?php

namespace App\Services\CityLedger;

use App\Enums\ArInvoiceStatus;
use App\Enums\ArInvoiceType;
use App\Models\ArInvoice;
use App\Models\Folio;
use App\Models\Trip;
use App\Services\Catalogues\BankAccountLines;
use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Folio\DocumentLines;
use App\Services\Folio\DocumentPayment;
use App\Services\Folio\FolioDocumentRows;
use App\Services\Folio\FolioPaymentRows;
use App\Services\Packages\TripInvoice;
use App\Services\Property\AmountInWords;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Reads an AR invoice or credit note and gathers what its PDF shows. An invoice prints the folio's lines through the
 * shared grouper with the Documents switches (the city ledger line left out), the Rooms block, the guest payments made
 * at the hotel and the amount due, which is the invoice amount. A credit note prints its reason and the invoice it
 * corrects and ignores the switches. The AR invoice of an agent trip (`trips.ar_invoice_id`) prints every lodge's folio
 * of the trip as the trip invoice does, with the guests' own payments. It writes nothing. See docs/15-city-ledger/02-ar-invoices.md#pdf.
 */
class ArInvoicePrinter
{
    public function __construct(
        private CompanyBillTo $billTo,
        private FolioDocumentRows $documentRows,
        private FolioPaymentRows $paymentRows,
        private DocumentLines $documentLines,
        private AmountInWords $amountInWords,
        private BankAccountLines $bankAccountLines,
        private TripInvoice $tripInvoice,
    ) {}

    public function forInvoice(ArInvoice $invoice): ArInvoiceDocument
    {
        $invoice->loadMissing(['property.settings', 'property.printSetting', 'company', 'folio.reservation', 'folio.event:id,number', 'folio.payerCompany', 'creditFor:id,number']);
        $company = $invoice->company;
        $isInvoice = $invoice->type === ArInvoiceType::Invoice;
        $issuedOn = $invoice->issued_on->format('j M Y');
        $dueOn = $invoice->due_on?->format('j M Y');
        $billToLines = $this->billTo->lines($company);
        $base = [
            'title' => $invoice->type->label(),
            'number' => $invoice->number,
            'isCreditNote' => ! $isInvoice,
            'companyName' => $company->name,
            'billToLines' => $billToLines,
            'issuedOn' => $issuedOn,
            'dueOn' => $dueOn,
            'creditFor' => $invoice->creditFor?->number,
            'reason' => $invoice->reason,
            'currency' => $invoice->property->settings?->currency,
            'total' => (string) $invoice->amount,
            'isVoid' => $invoice->status === ArInvoiceStatus::Void,
        ];

        if (! $isInvoice) {
            return new ArInvoiceDocument(...$base);
        }

        $settings = $invoice->property->printSetting;
        $folio = $invoice->folio;
        $groups = null;
        $rooms = [];
        $payments = [];
        $paid = '0.00';

        $trip = Trip::query()->where('ar_invoice_id', $invoice->id)->first();
        $tripParts = [];

        if ($trip !== null) {
            $document = $this->tripInvoice->for($trip);
            $tripParts = $document->parts;
            $payments = array_values(array_filter($document->payments, fn (DocumentPayment $payment): bool => $payment->billing === null));
            $paid = (string) array_reduce($payments, fn (BigDecimal $sum, DocumentPayment $payment): BigDecimal => $sum->minus($payment->amount), BigDecimal::zero())->toScale(2);
        } elseif ($folio instanceof Folio) {
            $property = $invoice->property;
            $units = $folio->reservation === null ? new EloquentCollection : $folio->reservation->units()->with(['roomType', 'guests.guest'])->orderBy('id')->get();
            $places = $this->documentRows->places($property, $units);
            $rows = $this->documentRows->for($property, $folio->lines()->orderBy('posting_date')->orderBy('id')->get(), $units, $places);
            $groups = $this->documentLines->group($rows, DocumentLineOptions::forInvoices($settings));
            $rooms = $settings->show_unit_on_lines ? [] : $this->documentRows->roomLines($this->documentRows->unitsOnFolio($folio, $rows, $units), $places);
            [$payments, $paid] = $this->paymentRows->for($property, collect([$folio->id => $folio]), $company->name, withCityLedger: false);
        }

        $amountDue = (string) $invoice->amount;

        return new ArInvoiceDocument(
            ...$base,
            strip: $this->strip($company->name, $billToLines, $issuedOn, $dueOn, $folio?->reservation->reference ?? $folio?->event?->number),
            rooms: $rooms,
            lines: $groups instanceof DocumentLineGroups && ($groups->groups !== [] || $groups->taxes !== []) ? $groups : null,
            payments: $payments,
            paid: $paid,
            amountDue: $amountDue,
            amountInWords: $settings->show_amount_in_words && $base['currency'] !== null ? $this->amountInWords->for($amountDue, $base['currency']) : null,
            paymentDetails: filled($settings->bank_details) ? $settings->bank_details : null,
            bankAccounts: $this->bankAccountLines->for($invoice->property),
            tripParts: $tripParts,
        );
    }

    /**
     * Bill to, Issued, Due and Reservation, the cells that have a value.
     *
     * @param  list<string>  $billToLines
     * @return list<array{label: string, lines: list<string>}>
     */
    private function strip(string $companyName, array $billToLines, string $issuedOn, ?string $dueOn, ?string $reference): array
    {
        $cells = [
            [__('Bill to'), [$companyName, ...$billToLines]],
            [__('Issued'), [$issuedOn]],
            [__('Due'), [(string) $dueOn]],
            [__('Reservation'), [(string) $reference]],
        ];
        $strip = [];

        foreach ($cells as [$label, $lines]) {
            $lines = array_values(array_filter($lines, filled(...)));

            if ($lines !== []) {
                $strip[] = ['label' => $label, 'lines' => $lines];
            }
        }

        return $strip;
    }
}
