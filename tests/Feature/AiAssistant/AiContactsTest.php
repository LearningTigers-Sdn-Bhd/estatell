<?php

use App\Actions\AiAssistant\FindOrStartApiThread;
use App\Actions\AiAssistant\PurgeAiMessageText;
use App\Actions\Guests\MergeGuests;
use App\Enums\AiChannel;
use App\Enums\AiPlace;
use App\Enums\AiThreadStatus;
use App\Features\AiAssistant;
use App\Models\AiConnection;
use App\Models\AiContact;
use App\Models\AiThread;
use App\Models\Guest;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/**
 * @return array{property: Property, staff: User}
 */
function aiContactsSetup(): array
{
    $property = Property::factory()->create();
    Feature::for($property)->activate(AiAssistant::class);

    return ['property' => $property, 'staff' => User::factory()->for($property)->withPermissions(['front-desk.view'])->create()];
}

test('threads from the same chat share one contact with the latest name and an encrypted phone', function () {
    $connection = AiConnection::factory()->create();
    $start = app(FindOrStartApiThread::class);

    $first = $start($connection, AiChannel::WhatsApp, '60123456789', 'Aisha');
    $firstSeen = now();
    $this->travel(25)->hours();
    $second = $start($connection, AiChannel::WhatsApp, '60123456789', 'Aisha Rahman');
    $start($connection, AiChannel::WhatsApp, '60123456789');

    $contact = AiContact::query()->sole();
    expect($second->id)->not->toBe($first->id)
        ->and($first->fresh()->ai_contact_id)->toBe($contact->id)
        ->and($second->ai_contact_id)->toBe($contact->id)
        ->and($contact->name)->toBe('Aisha Rahman')
        ->and($contact->phone)->toBe('+60123456789')
        ->and($contact->first_seen_at->timestamp)->toBe($firstSeen->timestamp)
        ->and($contact->last_seen_at->timestamp)->toBe(now()->timestamp)
        ->and($contact->guest_id)->toBeNull()
        ->and((string) DB::table('ai_contacts')->value('phone'))->not->toContain('123456789');
});

test('another channel or another property is another contact', function () {
    $connection = AiConnection::factory()->create();
    $start = app(FindOrStartApiThread::class);

    $start($connection, AiChannel::WhatsApp, '60123456789');
    $start($connection, AiChannel::Telegram, '60123456789');
    $start(AiConnection::factory()->create(), AiChannel::WhatsApp, '60123456789');

    expect(AiContact::query()->count())->toBe(3);
});

test('the purge clears the name and phone 90 days after the last message and keeps the guest link', function () {
    $guest = Guest::factory()->create();
    $old = AiContact::factory()->for($guest->property)->create(['name' => 'Aisha', 'phone' => '+60123456789', 'guest_id' => $guest->id, 'last_seen_at' => now()->subDays(91)]);
    $phoneOnly = AiContact::factory()->create(['phone' => '+60198881234', 'last_seen_at' => now()->subDays(91)]);
    $recent = AiContact::factory()->create(['name' => 'John', 'phone' => '+60191112222', 'last_seen_at' => now()->subDays(89)]);

    app(PurgeAiMessageText::class)();

    expect($old->fresh())->name->toBeNull()->phone->toBeNull()->guest_id->toBe($guest->id)
        ->and($phoneOnly->fresh()->phone)->toBeNull()
        ->and($recent->fresh())->name->toBe('John')->phone->toBe('+60191112222');
});

test('the migration creates contacts for existing chat API threads', function () {
    $property = Property::factory()->create();
    $api = ['place' => AiPlace::Api, 'channel' => AiChannel::WhatsApp, 'external_ref_hash' => hash('sha256', 'one')];
    $migration = require database_path('migrations/2026_12_03_180000_create_ai_contacts_table.php');
    $migration->down();
    $old = AiThread::factory()->for($property)->create([...$api, 'guest_name' => 'Aisha', 'created_at' => now()->subDays(5), 'last_message_at' => now()->subDays(4)]);
    $new = AiThread::factory()->for($property)->create([...$api, 'last_message_at' => now()->subDay()]);
    $otherProperty = AiThread::factory()->create($api);
    $lobby = AiThread::factory()->for($property)->create();

    $migration->up();

    $contact = AiContact::query()->where('property_id', $property->id)->sole();
    expect($contact->name)->toBe('Aisha')
        ->and($contact->phone)->toBeNull()
        ->and($contact->first_seen_at->timestamp)->toBe(now()->subDays(5)->timestamp)
        ->and($contact->last_seen_at->timestamp)->toBe(now()->subDay()->timestamp)
        ->and($old->fresh()->ai_contact_id)->toBe($contact->id)
        ->and($new->fresh()->ai_contact_id)->toBe($contact->id)
        ->and($otherProperty->fresh()->ai_contact_id)->not->toBeNull()->not->toBe($contact->id)
        ->and($lobby->fresh()->ai_contact_id)->toBeNull();
});

test('the Contacts tab lists this property contacts, last message first, with counts and the linked guest name', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $guest = Guest::factory()->for($property)->create(['full_name' => 'John Tan']);
    $linked = AiContact::factory()->for($property)->create(['name' => 'johnny', 'guest_id' => $guest->id, 'last_seen_at' => now()->subHour()]);
    $latest = AiContact::factory()->for($property)->create(['name' => 'Aisha', 'phone' => '+60123456789']);
    AiContact::factory()->create();
    AiThread::factory()->for($property)->create(['ai_contact_id' => $latest->id]);
    AiThread::factory()->for($property)->create(['ai_contact_id' => $latest->id, 'status' => AiThreadStatus::Closed, 'escalated_at' => now()]);

    $this->actingAs($staff)->get(route('ai-chats.contacts.index', $property))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ai-chats/contacts')
            ->has('contacts.data', 2)
            ->where('contacts.data.0.id', $latest->id)
            ->where('contacts.data.0.name', 'Aisha')
            ->where('contacts.data.0.phone', '+60123456789')
            ->where('contacts.data.0.isLinked', false)
            ->where('contacts.data.0.threads', 2)
            ->where('contacts.data.0.handovers', 1)
            ->where('contacts.data.1.id', $linked->id)
            ->where('contacts.data.1.name', 'John Tan')
            ->where('contacts.data.1.isLinked', true));
});

test('the Contacts tab filters and searches', function (array $filter, array $names) {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $guest = Guest::factory()->for($property)->create(['full_name' => 'John Tan']);
    AiContact::factory()->for($property)->create(['name' => 'Aisha', 'phone' => '+60123456789']);
    AiContact::factory()->for($property)->create(['name' => 'johnny', 'guest_id' => $guest->id, 'channel' => AiChannel::Telegram, 'last_seen_at' => now()->subDays(10)]);

    $this->actingAs($staff)->get(route('ai-chats.contacts.index', [$property, 'filter' => $filter]))
        ->assertInertia(fn (Assert $page) => $page->where('contacts.data', fn ($rows): bool => collect($rows)->pluck('name')->all() === $names));
})->with([
    'channel' => [['channel' => 'telegram'], ['John Tan']],
    'from' => [['from' => '2026-10-10'], ['Aisha']],
    'to' => [['to' => '2026-10-10'], ['John Tan']],
    'name' => [['search' => 'aish'], ['Aisha']],
    'linked guest name' => [['search' => 'tan'], ['John Tan']],
    'part of the phone' => [['search' => '345 67'], ['Aisha']],
    'local phone' => [['search' => '012-345 6789'], ['Aisha']],
    'international phone' => [['search' => '+60 12-345 6789'], ['Aisha']],
    'a phone in another channel' => [['search' => '345 67', 'channel' => 'telegram'], []],
    'percent sign' => [['search' => '%'], []],
]);

test('the Contacts tab runs the same number of queries for one or many contacts', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $addContact = fn () => AiContact::factory()->for($property)->create(['guest_id' => Guest::factory()->for($property)]);
    $url = route('ai-chats.contacts.index', $property);
    $addContact();
    $this->actingAs($staff)->get($url)->assertOk();

    $countQueries = function () use ($url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $one = $countQueries();
    collect(range(1, 4))->each($addContact);

    expect($countQueries())->toBe($one);
});

test('the Contacts tab needs front-desk.view and the AI assistant feature', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $other = User::factory()->for($property)->withPermissions([])->create();
    $url = route('ai-chats.contacts.index', $property);

    $this->actingAs($other)->get($url)->assertForbidden();
    $this->actingAs($staff)->get(route('ai-chats.contacts.index', Property::factory()->create()))->assertNotFound();

    Feature::for($property)->deactivate(AiAssistant::class);
    $this->get($url)->assertNotFound();
});

/**
 * @return array{property: Property, manager: User, contact: AiContact, guest: Guest}
 */
function aiContactLinkSetup(): array
{
    ['property' => $property] = aiContactsSetup();

    return [
        'property' => $property,
        'manager' => User::factory()->for($property)->withPermissions(['front-desk.view', 'guests.view', 'guests.manage'])->create(),
        'contact' => AiContact::factory()->for($property)->create(['name' => 'Aisha', 'phone' => '+60123456789']),
        'guest' => Guest::factory()->for($property)->create(['full_name' => 'Aisha Rahman', 'phone' => '+60123456789']),
    ];
}

test('the contact page lists its own threads, newest first', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $contact = AiContact::factory()->for($property)->create(['name' => 'Aisha']);
    $old = AiThread::factory()->for($property)->create(['ai_contact_id' => $contact->id, 'created_at' => now()->subDay()]);
    $new = AiThread::factory()->for($property)->create(['ai_contact_id' => $contact->id, 'status' => AiThreadStatus::Escalated, 'escalated_at' => now()]);
    AiThread::factory()->for($property)->create();

    $this->actingAs($staff)->get(route('ai-chats.contacts.show', [$property, $contact->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('ai-chats/contact')
            ->where('tab', 'threads')
            ->where('contact.threads', 2)
            ->where('contact.handovers', 1)
            ->where('threads.data', fn ($rows): bool => collect($rows)->pluck('id')->all() === [$new->id, $old->id])
            ->where('selectedThread', null)
            ->where('canLink', false));
});

test('the contact page opens only its own threads', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $contact = AiContact::factory()->for($property)->create();
    $own = AiThread::factory()->for($property)->create(['ai_contact_id' => $contact->id, 'status' => AiThreadStatus::Escalated, 'escalated_at' => now()]);
    $other = AiThread::factory()->for($property)->create();

    $this->actingAs($staff)->get(route('ai-chats.contacts.show', [$property, $contact->id, 'thread' => $own->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedThread.row.id', $own->id)->where('selectedThread.canResolve', true)->where('selectedThread.canClose', false));
    $this->get(route('ai-chats.contacts.show', [$property, $contact->id, 'thread' => $other->id]))
        ->assertInertia(fn (Assert $page) => $page->where('selectedThread', null));
});

test('the Details tab shows an archived guest', function () {
    ['property' => $property, 'staff' => $staff] = aiContactsSetup();
    $guest = Guest::factory()->for($property)->create(['full_name' => 'Archived User #1', 'anonymized_at' => now()]);
    $contact = AiContact::factory()->for($property)->create(['guest_id' => $guest->id]);

    $this->actingAs($staff)->get(route('ai-chats.contacts.details', [$property, $contact->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tab', 'details')
            ->where('contact.guestName', 'Archived User #1')
            ->where('contact.isGuestArchived', true));
});

test('guests with the same phone are suggested to staff who may link', function () {
    ['property' => $property, 'manager' => $manager, 'contact' => $contact, 'guest' => $guest] = aiContactLinkSetup();
    Guest::factory()->create(['phone' => '+60123456789']);
    $staff = User::factory()->for($property)->withPermissions(['front-desk.view'])->create();
    $url = route('ai-chats.contacts.show', [$property, $contact->id]);

    $this->actingAs($manager)->get($url)
        ->assertInertia(fn (Assert $page) => $page->has('matches', 1)->where('matches.0.guest.id', $guest->id)->where('matches.0.stays', 0)->where('canLink', true));
    $this->actingAs($staff)->get($url)->assertInertia(fn (Assert $page) => $page->has('matches', 0));

    $contact->update(['guest_id' => $guest->id]);
    $this->actingAs($manager)->get($url)->assertInertia(fn (Assert $page) => $page->has('matches', 0));
});

test('linking sets the guest once and logs it', function () {
    ['property' => $property, 'manager' => $manager, 'contact' => $contact, 'guest' => $guest] = aiContactLinkSetup();
    $other = Guest::factory()->for($property)->create();
    $url = route('ai-chats.contacts.link', [$property, $contact->id]);

    $this->actingAs($manager)->post($url, ['guest_id' => $guest->id])->assertRedirect()->assertInertiaFlash('toast.type', 'success');
    $this->post($url, ['guest_id' => $other->id])->assertRedirect()->assertInertiaFlash('toast.type', 'error');

    $log = Activity::query()->where('event', 'ai-assistant.contact-linked')->sole();
    expect($contact->fresh()->guest_id)->toBe($guest->id)
        ->and($log->properties['guest_id'])->toBe($guest->id)
        ->and($log->subject_id)->toBe($contact->id);
});

test('a merged or archived guest cannot be linked', function (string $state) {
    ['property' => $property, 'manager' => $manager, 'contact' => $contact, 'guest' => $guest] = aiContactLinkSetup();
    $guest->forceFill($state === 'merged' ? ['merged_into_id' => Guest::factory()->for($property)->create()->id] : ['anonymized_at' => now()])->save();

    $this->actingAs($manager)->post(route('ai-chats.contacts.link', [$property, $contact->id]), ['guest_id' => $guest->id])
        ->assertInertiaFlash('toast.type', 'error');

    expect($contact->fresh()->guest_id)->toBeNull()
        ->and(Activity::query()->where('event', 'ai-assistant.contact-linked')->count())->toBe(0);
})->with(['merged', 'archived']);

test('linking needs a guest of this property', function () {
    ['property' => $property, 'manager' => $manager, 'contact' => $contact] = aiContactLinkSetup();
    $url = route('ai-chats.contacts.link', [$property, $contact->id]);

    $this->actingAs($manager)->post($url, ['guest_id' => Guest::factory()->create()->id])->assertSessionHasErrors('guest_id');
    $this->post($url, ['guest_id' => ''])->assertSessionHasErrors(['guest_id' => 'Select a guest.']);

    expect($contact->fresh()->guest_id)->toBeNull();
});

test('unlinking clears the guest once and logs it', function () {
    ['property' => $property, 'manager' => $manager, 'contact' => $contact, 'guest' => $guest] = aiContactLinkSetup();
    $contact->update(['guest_id' => $guest->id]);
    $url = route('ai-chats.contacts.unlink', [$property, $contact->id]);

    $this->actingAs($manager)->delete($url)->assertRedirect()->assertInertiaFlash('toast.type', 'success');
    $this->delete($url)->assertInertiaFlash('toast.type', 'error');

    expect($contact->fresh()->guest_id)->toBeNull()
        ->and(Activity::query()->where('event', 'ai-assistant.contact-unlinked')->sole()->properties['guest_id'])->toBe($guest->id);
});

test('link and unlink need guests.manage', function () {
    ['property' => $property, 'contact' => $contact, 'guest' => $guest] = aiContactLinkSetup();
    $staff = User::factory()->for($property)->withPermissions(['front-desk.view', 'guests.view'])->create();

    $this->actingAs($staff)->post(route('ai-chats.contacts.link', [$property, $contact->id]), ['guest_id' => $guest->id])->assertForbidden();
    $this->delete(route('ai-chats.contacts.unlink', [$property, $contact->id]))->assertForbidden();
});

test('another property contact is not found', function () {
    ['property' => $property, 'manager' => $manager, 'guest' => $guest] = aiContactLinkSetup();
    $foreign = AiContact::factory()->create();

    $this->actingAs($manager)->get(route('ai-chats.contacts.show', [$property, $foreign->id]))->assertNotFound();
    $this->get(route('ai-chats.contacts.details', [$property, $foreign->id]))->assertNotFound();
    $this->post(route('ai-chats.contacts.link', [$property, $foreign->id]), ['guest_id' => $guest->id])->assertNotFound();
    $this->delete(route('ai-chats.contacts.unlink', [$property, $foreign->id]))->assertNotFound();
});

test('merging guests moves the contact link to the guest that stays', function () {
    ['property' => $property, 'contact' => $contact, 'guest' => $merged] = aiContactLinkSetup();
    $contact->update(['guest_id' => $merged->id]);
    $survivor = Guest::factory()->for($property)->create();

    expect(app(MergeGuests::class)(null, $survivor, $merged))->toBeTrue()
        ->and($contact->fresh()->guest_id)->toBe($survivor->id)
        ->and(Activity::query()->where('event', 'guest.merged')->sole()->properties['ai_contacts_moved'])->toBe(1);
});
