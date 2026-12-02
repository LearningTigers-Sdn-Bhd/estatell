<?php

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdateInvoiceSettings;
use App\Data\Property\PrintSettingsData;
use App\Enums\PdfFont;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdateInvoiceSettingsRequest;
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
 * Settings › Invoices: the switches the folio invoice and the AR invoice read. They live on the print settings row.
 * Every change saves by itself, so a success shows no toast. Before Basics these routes are a 404.
 * See docs/02-property/05-printing-settings.md#invoices-page.
 */
class InvoiceSettingsController extends Controller
{
    public function edit(Property $property, BankAccountLines $bankAccountLines): InertiaResponse|RedirectResponse
    {
        if ($property->printSetting === null) {
            return to_route('settings.edit', $property);
        }

        $property->load('printSetting.taxes');

        return Inertia::render('settings/invoices/edit', [
            'settings' => PrintSettingsData::fromModel($property->printSetting),
            'propertyName' => $property->name,
            'bankAccounts' => $bankAccountLines->for($property),
            'fonts' => PdfFont::options(),
        ]);
    }

    public function update(UpdateInvoiceSettingsRequest $request, Property $property, UpdateInvoiceSettings $updateInvoiceSettings): RedirectResponse
    {
        abort_if($property->printSetting === null, 404);

        $updateInvoiceSettings($request->user(), $property, $request->validated());

        return back();
    }

    /**
     * The real dompdf output of a sample invoice with the saved settings, shown inline.
     */
    public function sample(Property $property, PrintedPdf $printedPdf, SampleDocument $sampleDocument, BankAccountLines $bankAccountLines): Response
    {
        $settings = $property->printSetting;
        abort_if($settings === null, 404);
        $options = DocumentLineOptions::forInvoices($settings);

        return $printedPdf->make($property, 'pdf.document-sample', [
            'currency' => $property->settings->currency ?? Currency::of('MYR'),
            'groups' => $sampleDocument->groups($options),
            'title' => __('Invoice'),
            'notTaxInvoice' => false,
            'words' => $options->amountInWords,
            'showCancellationPolicy' => false,
            'bankAccounts' => $bankAccountLines->for($property),
            'paymentNotes' => $settings->bank_details,
        ])->stream('sample-invoice.pdf');
    }
}
