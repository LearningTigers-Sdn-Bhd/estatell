<?php

use App\Actions\Folio\CreateFolio;
use App\Actions\Reservations\SeedConfirmationLetter;
use App\Enums\DefaultRoleEnum;
use App\Enums\Locale;
use App\Enums\PropertyType;
use App\Enums\SystemTransactionCode;
use App\Enums\TermsDocumentKind;
use App\Models\BusinessDate;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RegistrationCardTerms;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TermsDocument;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Services\Reservations\ConfirmationLetterDocument;
use App\Services\Reservations\ConfirmationLetterResolver;
use Carbon\CarbonImmutable;

/**
 * An owner of a live property with an open business date (2026-10-10), the property's letters seeded (a default "Standard" letter in English and Malay) and
 * a booker named Tan Wei Ming.
 *
 * @return array{user: User, property: Property, reservation: Reservation, room: TransactionCode, letter: TermsDocument}
 */
function clSetup(): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    $property->forceFill(['status' => 'live'])->save();
    PropertySetting::factory()->for($property)->create(['check_in_time' => '15:00', 'check_out_time' => '12:00']);
    BusinessDate::factory()->create(['property_id' => $property->id]);
    $room = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);
    $setup = ['user' => $user, 'property' => $property, 'reservation' => Reservation::factory()->create(['property_id' => $property->id]), 'room' => $room];
    app(SeedConfirmationLetter::class)($setup['property'], PropertyType::Resort);
    $setup['reservation']->booker->forceFill(['full_name' => 'Tan Wei Ming', 'address_line1' => '12 Jalan Bunga', 'country_code' => 'MY'])->save();
    $setup['letter'] = $setup['property']->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('is_default', true)->sole();

    return $setup;
}

/** A unit of `$nights` nights from 2026-10-10, each priced at `$amount`. */
function clUnit(Reservation $reservation, int $nights = 1, string $amount = '100.00'): ReservationUnit
{
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => '2026-10-10',
        'departure_date' => CarbonImmutable::parse('2026-10-10')->addDays($nights)->toDateString(),
    ]);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['base_amount' => $amount, 'amount' => $amount]);

    return $unit;
}

function clPay(Reservation $reservation, ReservationUnit $unit, string $amount): void
{
    Payment::factory()->create([
        'folio_id' => app(CreateFolio::class)($reservation, $unit)->id,
        'payment_method_id' => PaymentMethod::factory()->create(['property_id' => $reservation->property_id])->id,
        'amount' => $amount,
    ]);
}

function clPublish(TermsDocument $document, string $body, Locale $locale = Locale::English): void
{
    RegistrationCardTerms::query()->create([
        'property_id' => $document->property_id,
        'terms_document_id' => $document->id,
        'locale' => $locale,
        'version' => (int) $document->versions()->forLocale($locale)->max('version') + 1,
        'body' => $body,
        'published_at' => now(),
    ]);
}

function clDocument(array $setup, ?Locale $locale = null): ConfirmationLetterDocument
{
    $property = $setup['property']->fresh();
    $reservation = $setup['reservation']->fresh();
    $letter = app(ConfirmationLetterResolver::class)->resolve($property, $reservation, $locale);

    return app(ConfirmationLetterBuilder::class)->for($property, $reservation, $letter);
}

/** @return array<string, list<string>> */
function clRows(ConfirmationLetterDocument $document): array
{
    return collect($document->bookingRows)->mapWithKeys(fn (array $row): array => [$row['label'] => $row['lines']])->all();
}

function clUrl(array $setup, array $query = []): string
{
    return route('reservations.confirmation-letter', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, ...$query]);
}
