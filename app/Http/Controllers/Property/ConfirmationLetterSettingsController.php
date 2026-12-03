<?php

namespace App\Http\Controllers\Property;

use App\Actions\Property\SaveConfirmationLetterLayout;
use App\Data\Property\ConfirmationLetterBlockData;
use App\Data\Property\PrintSettingsData;
use App\Enums\ConfirmationLetterTitle;
use App\Enums\Locale;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\SaveConfirmationLetterLayoutRequest;
use App\Models\ConfirmationLetterBlockSetting;
use App\Models\Property;
use App\Services\Catalogues\BankAccountLines;
use App\Services\Property\SampleDocument;
use App\Services\Reservations\ConfirmationLetterPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Confirmation letter › Layout: the title, and which blocks print in what order. The form saves on every
 * change, so a success shows no toast. See docs/12-reservations/17-confirmation-letter.md#settings-ui.
 */
class ConfirmationLetterSettingsController extends Controller
{
    public function layout(Property $property, BankAccountLines $bankAccountLines, SampleDocument $sampleDocument): Response|RedirectResponse
    {
        if ($property->confirmationLetterSetting === null || $property->printSetting === null) {
            return to_route('settings.edit', $property);
        }

        $property->load('printSetting.taxes');

        return Inertia::render('settings/confirmation-letter/layout', [
            'title' => $property->confirmationLetterSetting->title,
            'titles' => ConfirmationLetterTitle::options(),
            'blocks' => $property->confirmationLetterBlocks()
                ->orderBy('position')
                ->get()
                ->map(fn (ConfirmationLetterBlockSetting $row): ConfirmationLetterBlockData => ConfirmationLetterBlockData::fromModel($row)),
            'print' => PrintSettingsData::fromModel($property->printSetting),
            'sampleDocument' => $sampleDocument->previewProps($property),
            'bankAccounts' => $bankAccountLines->for($property, ', '),
        ]);
    }

    public function update(SaveConfirmationLetterLayoutRequest $request, Property $property, SaveConfirmationLetterLayout $saveConfirmationLetterLayout): RedirectResponse
    {
        abort_if($property->confirmationLetterSetting === null, 404);

        if (! $saveConfirmationLetterLayout($property, $request->user(), $request->title(), $request->visibilities(), $request->order())) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The layout could not be saved. Reload the page and try again.')]);
        }

        return to_route('settings.confirmation-letter.layout', $property);
    }

    /**
     * A sample letter as a PDF, with sample booking details and the property's own layout, default letter text,
     * policies and bank accounts. `?locale=` picks the language, else the property default.
     */
    public function sample(Request $request, Property $property, ConfirmationLetterPdf $confirmationLetterPdf): HttpResponse
    {
        abort_if($property->confirmationLetterSetting === null, 404);

        $locale = Locale::tryFrom((string) $request->query('locale')) ?? $property->settings->default_locale;
        ['document' => $document, 'pdf' => $pdf] = $confirmationLetterPdf->sample($property, $locale);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$document->fileName.'"',
        ]);
    }
}
