<?php

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdateBookingSummarySettings;
use App\Data\Property\BookingSummarySettingsData;
use App\Data\Property\PrintSettingsData;
use App\Enums\BookingSummaryTitle;
use App\Enums\DocumentDetailLevel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdateBookingSummarySettingsRequest;
use App\Models\Property;
use App\Services\Catalogues\BankAccountLines;
use App\Services\Folio\DocumentLineOptions;
use App\Services\Property\PrintedPdf;
use App\Services\Property\SampleDocument;
use Brick\Money\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Settings › Booking summary: what the booking summary of a reservation or an event shows. The forms save on every
 * change, so a success shows no toast. A property gets these settings at Basics, so before that these routes are a
 * 404. See docs/12-reservations/08-booking-summary.md#settings.
 */
class BookingSummarySettingsController extends Controller
{
    /**
     * General tab: the title, the cancellation policy and the payment details.
     */
    public function general(Property $property, BankAccountLines $bankAccountLines): InertiaResponse|RedirectResponse
    {
        if ($property->bookingSummarySetting === null) {
            return to_route('settings.edit', $property);
        }

        return $this->renderTab($property, 'general', $bankAccountLines);
    }

    /**
     * Details tab: how the charge lines print.
     */
    public function details(Property $property, BankAccountLines $bankAccountLines): InertiaResponse|RedirectResponse
    {
        if ($property->bookingSummarySetting === null) {
            return to_route('settings.edit', $property);
        }

        return $this->renderTab($property, 'details', $bankAccountLines);
    }

    public function update(UpdateBookingSummarySettingsRequest $request, Property $property, UpdateBookingSummarySettings $updateBookingSummarySettings): RedirectResponse
    {
        abort_if($property->bookingSummarySetting === null, 404);

        $updateBookingSummarySettings($request->user(), $property, $request->validated());

        return back();
    }

    /**
     * The real dompdf output of a sample booking summary with the saved settings, shown inline.
     */
    public function sample(Property $property, PrintedPdf $printedPdf, SampleDocument $sampleDocument, BankAccountLines $bankAccountLines): Response
    {
        $settings = $property->bookingSummarySetting;
        abort_if($settings === null || $property->printSetting === null, 404);
        $options = DocumentLineOptions::forBookingSummary($settings, $settings->show_tax_columns);

        return $printedPdf->make($property, 'pdf.document-sample', [
            'currency' => $property->settings->currency ?? Currency::of('MYR'),
            'groups' => $sampleDocument->groups($options),
            'title' => $settings->title->label(),
            'notTaxInvoice' => true,
            'words' => $options->amountInWords,
            'showCancellationPolicy' => $settings->show_cancellation_policy,
            'bankAccounts' => $settings->show_payment_details ? $bankAccountLines->for($property) : [],
            'paymentNotes' => $settings->show_payment_details ? $property->printSetting->bank_details : null,
            'billToLines' => [
                ...($settings->show_bill_to_address ? ['Level 5, Menara Acme', '88000 Kota Kinabalu Sabah', 'Malaysia'] : []),
                ...($settings->show_company_tax_numbers ? [__('SST no. :number', ['number' => 'W10-1808-32000123'])] : []),
            ],
        ])->stream('sample-booking-summary.pdf');
    }

    /**
     * Both tabs draw the same preview, so both get the switches, the print look, the bank accounts and the sample.
     *
     * @param  'general'|'details'  $tab
     */
    private function renderTab(Property $property, string $tab, BankAccountLines $bankAccountLines): InertiaResponse
    {
        $property->load('printSetting.taxes');

        return Inertia::render('settings/booking-summary/edit', [
            'tab' => $tab,
            'settings' => BookingSummarySettingsData::fromModel($property->bookingSummarySetting),
            'print' => PrintSettingsData::fromModel($property->printSetting),
            'bankAccounts' => $bankAccountLines->for($property),
            'sampleDocument' => app(SampleDocument::class)->previewProps($property),
            'titles' => BookingSummaryTitle::options(),
            'detailLevels' => DocumentDetailLevel::options(),
        ]);
    }
}
