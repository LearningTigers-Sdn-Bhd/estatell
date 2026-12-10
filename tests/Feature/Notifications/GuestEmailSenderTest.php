<?php

use App\Actions\Notifications\SendGuestEmail;
use App\Enums\GuestEmail;
use App\Enums\PermissionEnum;
use App\Models\GuestEmailSend;
use App\Models\Property;
use App\Models\PropertyEmailSetting;
use App\Models\User;
use App\Notifications\StayCheckedOutThanks;
use App\Services\Notifications\GuestEmailSender;
use App\Services\Notifications\GuestEmailText;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    config(['mail.guest_from.address' => 'bookings@guests.estatell.test']);
});

function senderProperty(array $attributes = []): Property
{
    return Property::factory()->create(['name' => 'Sand Bay Resort', 'slug' => 'sandbay', 'contact_email' => 'hello@sandbay.test', ...$attributes]);
}

it('sends from the slug address with the property name and contact email by default', function () {
    $sender = app(GuestEmailSender::class)->for(senderProperty());

    expect($sender)
        ->name->toBe('Sand Bay Resort')
        ->address->toBe('sandbay@guests.estatell.test')
        ->replyTo->toBe('hello@sandbay.test');
});

it('falls back to the plain guest address without a slug and to no reply-to without a contact email', function () {
    $sender = app(GuestEmailSender::class)->for(senderProperty(['slug' => null, 'contact_email' => null]));

    expect($sender)
        ->address->toBe('bookings@guests.estatell.test')
        ->replyTo->toBeNull();
});

it('uses the saved sender name and reply-to', function () {
    $property = senderProperty();
    PropertyEmailSetting::factory()->for($property)->create(['sender_name' => 'Sand Bay Front Desk', 'reply_to' => 'frontdesk@sandbay.test']);

    expect(app(GuestEmailSender::class)->for($property))
        ->name->toBe('Sand Bay Front Desk')
        ->replyTo->toBe('frontdesk@sandbay.test');
});

it('sends a guest email from the property sender and keeps the From address on the copy', function () {
    $property = senderProperty();
    PropertyEmailSetting::factory()->for($property)->create(['sender_name' => 'Sand Bay Front Desk', 'reply_to' => 'frontdesk@sandbay.test']);
    $sent = null;
    Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
        $sent = $event->message;
    });

    $send = app(SendGuestEmail::class)($property->id, null, GuestEmail::ThankYou, 'ali@gmail.com', new StayCheckedOutThanks('Thank you for staying at Sand Bay Resort', ['Hello Ali,'], 'Sand Bay Resort', 'R-1001', '2026-10-12', '2026-10-14'));

    expect($sent)->toBeInstanceOf(Email::class)
        ->and($sent->getFrom()[0]->toString())->toBe('"Sand Bay Front Desk" <sandbay@guests.estatell.test>')
        ->and($sent->getReplyTo()[0]->getAddress())->toBe('frontdesk@sandbay.test')
        ->and($send->from_address)->toBe('sandbay@guests.estatell.test');
});

it('shows the sender on the General tab', function () {
    $owner = User::factory()->owner()->create();
    $owner->property->forceFill(['name' => 'Sand Bay Resort', 'slug' => 'sandbay', 'contact_email' => 'hello@sandbay.test'])->save();

    $this->actingAs($owner)
        ->get(route('settings.emails.general', $owner->property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/emails/general')
            ->where('sender.senderName', null)
            ->where('sender.defaultSenderName', 'Sand Bay Resort')
            ->where('sender.defaultReplyTo', 'hello@sandbay.test')
            ->where('sender.sendsFrom', 'sandbay@guests.estatell.test')
            ->where('hasEmailsTab', true));
});

it('opens the General tab from Settings › Emails while there is no email to edit', function () {
    // Every property sends Thank you today, so the list is never empty; this keeps the fallback covered.
    $this->mock(GuestEmailText::class, fn (MockInterface $mock) => $mock->shouldReceive('available')->andReturn([]));
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->get(route('settings.emails.index', $owner->property->code))
        ->assertRedirect(route('settings.emails.general', $owner->property->code));
});

it('saves the sender and logs the old and new values', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('settings.emails.general.update', $owner->property->code), ['sender_name' => ' Sand Bay Front Desk ', 'reply_to' => 'frontdesk@sandbay.test'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PropertyEmailSetting::query()->sole())
        ->property_id->toBe($owner->property_id)
        ->sender_name->toBe('Sand Bay Front Desk')
        ->reply_to->toBe('frontdesk@sandbay.test')
        ->and(Activity::query()->where('event', 'email_settings.updated')->sole()->properties->all())
        ->toMatchArray([
            'old' => ['sender_name' => null, 'reply_to' => null],
            'attributes' => ['sender_name' => 'Sand Bay Front Desk', 'reply_to' => 'frontdesk@sandbay.test'],
        ]);
});

it('saves empty fields as the defaults and logs nothing when nothing changed', function () {
    $owner = User::factory()->owner()->create();
    PropertyEmailSetting::factory()->for($owner->property)->create(['sender_name' => null, 'reply_to' => null]);

    $this->actingAs($owner)
        ->put(route('settings.emails.general.update', $owner->property->code), ['sender_name' => '', 'reply_to' => ''])
        ->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'email_settings.updated')->exists())->toBeFalse();
});

it('refuses a sender name with <, > or @ and a reply-to that is not an email', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)
        ->put(route('settings.emails.general.update', $owner->property->code), ['sender_name' => 'Sand Bay <bookings@x.test>', 'reply_to' => 'front desk'])
        ->assertSessionHasErrors(['sender_name', 'reply_to']);

    expect(PropertyEmailSetting::query()->exists())->toBeFalse();
});

it('needs settings access, and never opens another property', function () {
    $staff = User::factory()->for(Property::factory())->withPermissions([PermissionEnum::ReservationsView])->create();
    $owner = User::factory()->owner()->create();

    $this->actingAs($staff)
        ->get(route('settings.emails.general', $staff->property->code))
        ->assertForbidden();
    $this->actingAs($owner)
        ->get(route('settings.emails.general', Property::factory()->create()->code))
        ->assertNotFound();
});

it('keeps the From address of an earlier copy when the slug changes', function () {
    $property = senderProperty();
    $send = GuestEmailSend::factory()->for($property)->create(['from_address' => 'sandbay@guests.estatell.test']);

    $property->forceFill(['slug' => 'sandbay-resort'])->save();

    expect($send->fresh()->from_address)->toBe('sandbay@guests.estatell.test');
});
