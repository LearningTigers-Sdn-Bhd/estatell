<?php

namespace App\Data\Reservations;

use App\Data\Property\PrintLookData;
use App\Enums\ConfirmationLetterBlock;
use App\Enums\Locale;
use App\Enums\TermsPlaceholder;
use App\Models\Property;
use App\Services\Reservations\ConfirmationLetterDocument;
use App\Services\Reservations\ResolvedLetter;
use Spatie\LaravelData\Data;

/**
 * The confirmation letter preview sheet of one booking in one language. The recipient, rows and footer blocks keep the ones
 * the booking's switches hide, so the browser shows and hides them as the switches move. `body` is raw text with
 * placeholders; the browser fills it from `placeholderValues` for display only.
 * See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
 */
class ConfirmationLetterSheetData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $locales  the chosen one first
     * @param  list<string>  $recipient
     * @param  array<string, string>  $placeholderValues
     * @param  list<array{block: string, label: string, lines: list<string>}>  $bookingRows
     * @param  list<array{block: string, heading: string, lines: list<string>}>  $footer
     * @param  list<string>  $priceBlocks  the blocks the Prices switch hides
     */
    public function __construct(
        public string $locale,
        public array $locales,
        public string $title,
        public string $reference,
        public string $date,
        public string $propertyName,
        public PrintLookData $look,
        public array $recipient,
        public string $body,
        public array $placeholderValues,
        public string $bookingHeading,
        public array $bookingRows,
        public array $footer,
        public bool $edited,
        public ?string $sourceName,
        public bool $showRecipient,
        public bool $showPrices,
        public bool $showCancellationPolicy,
        public bool $showPaymentDetails,
        public bool $offersRecipientSwitch,
        public bool $offersPricesSwitch,
        public bool $offersCancellationPolicySwitch,
        public bool $offersPaymentDetailsSwitch,
        public array $priceBlocks,
        public bool $canEdit,
        public bool $canSaveAsTemplate,
    ) {}

    /**
     * @param  array<string, string>  $placeholderValues
     */
    public static function forLetter(Property $property, ResolvedLetter $letter, ConfirmationLetterDocument $document, array $placeholderValues, bool $canEdit, bool $canSaveAsTemplate): self
    {
        $priceBlocks = array_map(fn (ConfirmationLetterBlock $block): string => $block->value, ConfirmationLetterBlock::switchedByPrices());
        $footerBlocks = array_column($document->footer, 'block');

        return new self(
            locale: $letter->locale->value,
            locales: array_map(fn (Locale $locale): array => ['value' => $locale->value, 'label' => $locale->label()], $letter->locales),
            title: $document->title,
            reference: $document->reference,
            date: $document->date->settings(['locale' => $letter->locale->value])->translatedFormat('j F Y'),
            propertyName: $property->name,
            look: PrintLookData::forProperty($property, withLogo: true),
            recipient: $document->recipient,
            body: $letter->body ?? TermsPlaceholder::BookingDetails->token(),
            placeholderValues: $placeholderValues,
            bookingHeading: __('Your booking'),
            bookingRows: $document->bookingRows,
            footer: $document->footer,
            edited: $letter->edit !== null,
            sourceName: $letter->document?->name,
            showRecipient: $letter->edit === null || $letter->edit->show_recipient,
            showPrices: $letter->edit === null || $letter->edit->show_prices,
            showCancellationPolicy: $letter->edit === null || $letter->edit->show_cancellation_policy,
            showPaymentDetails: $letter->edit === null || $letter->edit->show_payment_details,
            offersRecipientSwitch: $document->recipient !== [],
            offersPricesSwitch: collect($document->bookingRows)->contains(fn (array $row): bool => in_array($row['block'], $priceBlocks, true)),
            offersCancellationPolicySwitch: in_array(ConfirmationLetterBlock::CancellationPolicy->value, $footerBlocks, true),
            offersPaymentDetailsSwitch: in_array(ConfirmationLetterBlock::PaymentDetails->value, $footerBlocks, true),
            priceBlocks: $priceBlocks,
            canEdit: $canEdit,
            canSaveAsTemplate: $canEdit && $canSaveAsTemplate,
        );
    }
}
