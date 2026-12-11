<?php

use App\Enums\GuestEmail;
use App\Features\BookingEngine;
use App\Features\Concierge;
use App\Models\Company;
use App\Models\Guest;
use App\Models\PropertyGuestEmail;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Notifications\BookingEmailValues;
use App\Services\Notifications\GuestEmailText;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

function editableEmailsOwner(): User
{
    $owner = User::factory()->owner()->create();
    $owner->property->forceFill(['name' => 'Kopi Lane Inn', 'contact_phone' => '+60 88 123 456'])->save();

    return $owner;
}

it('lists Booking confirmation and Concierge stay link only with their features, and Thank you and the reminders always', function () {
    $owner = editableEmailsOwner();
    $text = app(GuestEmailText::class);

    expect($text->available($owner->property))->toBe([GuestEmail::ThankYou, GuestEmail::PaymentReminder, GuestEmail::PreArrival]);

    Feature::for($owner->property)->activate([BookingEngine::class, Concierge::class]);

    expect($text->available($owner->property))->toBe([GuestEmail::BookingConfirmation, GuestEmail::ConciergeStayLink, GuestEmail::ThankYou, GuestEmail::PaymentReminder, GuestEmail::PreArrival]);
});

it('fills the booking placeholders from the reservation', function () {
    $owner = editableEmailsOwner();
    $booker = Guest::factory()->create(['property_id' => $owner->property_id, 'full_name' => 'Ali Hassan']);
    $reservation = Reservation::factory()->create(['property_id' => $owner->property_id, 'booker_guest_id' => $booker->id]);
    ReservationUnit::factory()->create(['reservation_id' => $reservation->id, 'arrival_date' => '2026-11-02', 'departure_date' => '2026-11-05']);
    ReservationUnit::factory()->create(['reservation_id' => $reservation->id, 'arrival_date' => '2026-11-03', 'departure_date' => '2026-11-06']);

    $values = app(BookingEmailValues::class)->for($owner->property, $reservation, 'Ali', 'https://booking.test/manage/x', 'Hi {guest_name}');

    expect($values)->toMatchArray([
        'guest_name' => 'Ali',
        'booker_name' => 'Ali Hassan',
        'short_code' => $reservation->short_code,
        'reference' => $reservation->reference,
        'arrival' => '2 Nov 2026',
        'departure' => '6 Nov 2026',
        'nights' => '4',
        'total' => '',
        'manage_link' => 'https://booking.test/manage/x',
        'hotel_name' => 'Kopi Lane Inn',
        'hotel_phone' => '+60 88 123 456',
    ]);
});

it('leaves the total empty when a company pays', function () {
    $owner = editableEmailsOwner();
    $reservation = Reservation::factory()->create(['property_id' => $owner->property_id, 'company_id' => Company::factory()->create(['property_id' => $owner->property_id])->id]);
    ReservationUnit::factory()->create(['reservation_id' => $reservation->id]);

    expect(app(BookingEmailValues::class)->for($owner->property, $reservation, 'Ali', null, 'Total {total}')['total'])->toBe('');
});

it('opens the editor of a booking email with its default text, shared placeholders and a preview', function (GuestEmail $email, string $subject, string $fixedPart) {
    $owner = editableEmailsOwner();
    Feature::for($owner->property)->activate([BookingEngine::class, Concierge::class]);

    $this->actingAs($owner)
        ->get(route('settings.emails.edit', [$owner->property->code, $email->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/emails/edit')
            ->where('email.subject', $email->defaultSubject())
            ->where('email.customised', false)
            ->has('email.placeholders', 11)
            ->where('preview.subject', $subject)
            ->where('preview.html', fn (string $html): bool => str_contains($html, 'Hello Ali,') && str_contains($html, $fixedPart)));
})->with([
    [GuestEmail::BookingConfirmation, 'Your booking at Kopi Lane Inn is confirmed', 'Manage booking'],
    [GuestEmail::ConciergeStayLink, 'Your stay at Kopi Lane Inn: your link', 'Open my stay'],
    [GuestEmail::ThankYou, 'Thank you for staying at Kopi Lane Inn', 'View your invoice and receipts'],
]);

it('saves a booking email in the property\'s words', function () {
    $owner = editableEmailsOwner();

    $this->actingAs($owner)
        ->put(route('settings.emails.update', [$owner->property->code, 'thank_you']), ['subject' => 'Thanks from {hotel_name}', 'body' => "Hi {guest_name},\n\nSee you again in {hotel_name}."])
        ->assertSessionHasNoErrors();

    expect(PropertyGuestEmail::query()->sole())
        ->email->toBe(GuestEmail::ThankYou)
        ->subject->toBe('Thanks from {hotel_name}');
});

it('refuses a short link and more than two links', function (string $body, string $field, string $message) {
    $owner = editableEmailsOwner();

    $this->actingAs($owner)
        ->put(route('settings.emails.update', [$owner->property->code, 'thank_you']), ['subject' => 'Thanks', 'body' => $body])
        ->assertSessionHasErrors([$field => $message]);

    expect(PropertyGuestEmail::query()->exists())->toBeFalse();
})->with([
    'a short link' => ['Our spa: bit.ly/spa-offer', 'body', 'Use the full link. Short links often send emails to spam.'],
    'three links' => ['See https://a.test, https://b.test and www.c.test', 'body', 'Use at most 2 links. Booking links are added for you.'],
]);

it('allows two full links', function () {
    $owner = editableEmailsOwner();

    $this->actingAs($owner)
        ->put(route('settings.emails.update', [$owner->property->code, 'thank_you']), ['subject' => 'Thanks', 'body' => 'Review us at https://maps.test/x or www.kopilane.test'])
        ->assertSessionHasNoErrors();
});

it('refuses a placeholder the email does not know', function () {
    $owner = editableEmailsOwner();

    $this->actingAs($owner)
        ->put(route('settings.emails.update', [$owner->property->code, 'thank_you']), ['subject' => 'Thanks', 'body' => 'Hi {invoice_number}'])
        ->assertSessionHasErrors(['body']);
});

it('hides Booking confirmation without the booking engine', function () {
    $owner = editableEmailsOwner();

    $this->actingAs($owner)
        ->get(route('settings.emails.edit', [$owner->property->code, 'booking_confirmation']))
        ->assertNotFound();
});
