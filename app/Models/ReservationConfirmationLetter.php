<?php

namespace App\Models;

use App\Enums\Locale;
use Carbon\CarbonImmutable;
use Database\Factories\ReservationConfirmationLetterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Staff edits to one booking's confirmation letter in one language: the text and four switches. It prints instead of
 * the letter template until it is reset. See docs/12-reservations/17-confirmation-letter.md#data-model.
 *
 * @property int $id
 * @property int $property_id
 * @property int $reservation_id
 * @property Locale $locale
 * @property int|null $terms_document_id the letter the text came from
 * @property string $body
 * @property bool $show_recipient
 * @property bool $show_prices
 * @property bool $show_cancellation_policy
 * @property bool $show_payment_details
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Reservation $reservation
 * @property-read TermsDocument|null $termsDocument
 */
#[Fillable(['property_id', 'reservation_id', 'locale', 'terms_document_id', 'body', 'show_recipient', 'show_prices', 'show_cancellation_policy', 'show_payment_details', 'updated_by'])]
class ReservationConfirmationLetter extends Model
{
    /** @use HasFactory<ReservationConfirmationLetterFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'locale' => Locale::class,
            'show_recipient' => 'boolean',
            'show_prices' => 'boolean',
            'show_cancellation_policy' => 'boolean',
            'show_payment_details' => 'boolean',
        ];
    }

    /** @return BelongsTo<Property, $this> */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<TermsDocument, $this> */
    public function termsDocument(): BelongsTo
    {
        return $this->belongsTo(TermsDocument::class);
    }
}
