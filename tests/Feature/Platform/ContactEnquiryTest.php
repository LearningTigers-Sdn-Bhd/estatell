<?php

use App\Actions\Platform\UpdateContactEnquiryStatus;
use App\Enums\ContactEnquiryInterest;
use App\Enums\ContactEnquirySource;
use App\Enums\ContactEnquiryStatus;
use App\Models\ContactEnquiry;
use App\Models\User;
use App\Notifications\ContactEnquiryReceived;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function validEnquiry(array $overrides = []): array
{
    return [
        'hotel_name' => 'Sandbay Resort',
        'location' => 'Kota Kinabalu, Sabah',
        'name' => 'Aisyah Rahman',
        'email' => 'aisyah@sandbay.test',
        'phone' => '+6012 345 6789',
        'department' => 'management',
        'job_title' => 'General Manager',
        'interests' => ['pms', 'channel_manager'],
        'property_type' => 'resort',
        'room_count' => 42,
        'location_count' => 2,
        'country_code' => 'MY',
        'timeline' => 'asap',
        'current_system' => 'Excel',
        'message' => 'We want a PMS and channel manager.',
        ...$overrides,
    ];
}

test('anyone can open the contact page', function () {
    $this->get(route('contact'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('contact')->where('sent', false));
});

test('a visitor sends an enquiry, it is saved and the sales inbox is told', function () {
    Notification::fake();
    config(['estatell.contact_notify_email' => 'sales@estatell.test']);

    $this->post(route('contact.store'), validEnquiry())
        ->assertRedirect(route('contact'))
        ->assertSessionHas('contact_sent', true);

    $enquiry = ContactEnquiry::query()->sole();
    expect($enquiry->hotel_name)->toBe('Sandbay Resort')
        ->and($enquiry->room_count)->toBe(42)
        ->and($enquiry->status)->toBe(ContactEnquiryStatus::New)
        ->and($enquiry->source)->toBe(ContactEnquirySource::Estatell)
        ->and($enquiry->location_count)->toBe(2)
        ->and($enquiry->interests->pluck('interest')->all())->toBe([ContactEnquiryInterest::PropertyManagementSystem, ContactEnquiryInterest::ChannelManager]);

    Notification::assertSentOnDemand(
        ContactEnquiryReceived::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'sales@estatell.test'
            && $notification->enquiry->is($enquiry),
    );
});

test('the page shows the thank you state once after sending', function () {
    Notification::fake();

    $this->post(route('contact.store'), validEnquiry());

    $this->get(route('contact'))->assertInertia(fn (Assert $page) => $page->where('sent', true));
    $this->get(route('contact'))->assertInertia(fn (Assert $page) => $page->where('sent', false));
});

test('required fields must be filled and every field is checked', function (string $field, mixed $value) {
    Notification::fake();

    $this->post(route('contact.store'), validEnquiry([$field => $value]))
        ->assertSessionHasErrors($field);

    expect(ContactEnquiry::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'hotel name' => ['hotel_name', ''],
    'name' => ['name', ''],
    'email' => ['email', 'not-an-email'],
    'phone' => ['phone', 'call me'],
    'rooms missing' => ['room_count', ''],
    'rooms zero' => ['room_count', 0],
    'department' => ['department', 'astronaut'],
    'job title' => ['job_title', ''],
    'no interest' => ['interests', []],
    'property type' => ['property_type', ''],
    'locations zero' => ['location_count', 0],
    'country' => ['country_code', 'XX'],
    'timeline' => ['timeline', 'yesterday'],
    'message too long' => ['message', str_repeat('a', 2001)],
]);

test('an unknown or repeated interest is refused', function (array $interests) {
    Notification::fake();

    $this->post(route('contact.store'), validEnquiry(['interests' => $interests]))->assertSessionHasErrors('interests.0');

    expect(ContactEnquiry::query()->count())->toBe(0);
})->with([
    'unknown' => [['teleporter']],
    'repeated' => [['pms', 'pms']],
]);

test('the city, timeline, current system and message are optional', function () {
    Notification::fake();

    $this->post(route('contact.store'), validEnquiry(['location' => '', 'timeline' => '', 'current_system' => '', 'message' => '']))
        ->assertSessionHasNoErrors();

    $enquiry = ContactEnquiry::query()->sole();
    expect($enquiry->message)->toBeNull();

    $mail = (new ContactEnquiryReceived($enquiry))->toMail(new stdClass);
    expect((string) $mail->render())->toContain('Property management system, Channel manager')->not->toContain('Current system');
});

test('the NoddingGate form saves an enquiry labelled NoddingGate, whatever source the visitor sends', function () {
    Notification::fake();

    $this->withHeader('Origin', 'https://noddinggate.com')
        ->postJson('/api/noddinggate/enquiries', validEnquiry(['source' => 'estatell']))
        ->assertCreated()
        ->assertHeader('Access-Control-Allow-Origin', '*');

    $enquiry = ContactEnquiry::query()->sole();
    expect($enquiry->source)->toBe(ContactEnquirySource::NoddingGate)
        ->and($enquiry->interests)->toHaveCount(2);
    expect((string) (new ContactEnquiryReceived($enquiry))->toMail(new stdClass)->render())->toContain('NoddingGate');
    Notification::assertSentOnDemand(ContactEnquiryReceived::class);
});

test('text from the form cannot add links or formatting to the alert email', function () {
    $text = "[Reset](https://evil.test) **now** <a href='https://evil.test'>x</a> | cell \\[y](https://evil.test)";
    $enquiry = ContactEnquiry::factory()->create([
        ...array_fill_keys(['hotel_name', 'location', 'name', 'job_title', 'current_system'], $text),
        'message' => "Hi\n\n".$text,
    ]);

    $message = (new ContactEnquiryReceived($enquiry))->toMail(new stdClass);
    $html = (string) $message->render();

    expect($html)->not->toMatch('/<a [^>]*evil/')->not->toContain('<strong>now')
        ->and(html_entity_decode(strip_tags($html)))->toContain('[Reset](https://evil.test) **now**')
        ->and((string) app(Markdown::class)->renderText($message->markdown, $message->data()))->toContain('[Reset](https://evil.test) **now**');
});

test('the NoddingGate form gets field errors as JSON, refuses bots and is throttled', function () {
    Notification::fake();

    $this->postJson('/api/noddinggate/enquiries', validEnquiry(['email' => 'nope']))->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/noddinggate/enquiries', validEnquiry(['website' => 'https://spam.test']))->assertUnprocessable();
    expect(ContactEnquiry::query()->count())->toBe(0);

    foreach (range(1, 3) as $ignored) {
        $this->postJson('/api/noddinggate/enquiries', validEnquiry())->assertCreated();
    }

    $this->postJson('/api/noddinggate/enquiries', validEnquiry())->assertTooManyRequests();
});

test('admins filter enquiries by source', function () {
    ContactEnquiry::factory()->create();
    $enquiry = ContactEnquiry::factory()->fromNoddingGate()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.enquiries.index', ['filter' => ['source' => 'noddinggate']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('enquiries.data', 1)
            ->where('enquiries.data.0.id', $enquiry->id)
            ->where('enquiries.data.0.source.label', 'NoddingGate'));
});

test('a filled honeypot is refused and saves nothing', function () {
    Notification::fake();

    $this->post(route('contact.store'), validEnquiry(['website' => 'https://spam.test']))
        ->assertSessionHasErrors('website');

    expect(ContactEnquiry::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('the form is throttled', function () {
    Notification::fake();

    foreach (range(1, 5) as $ignored) {
        $this->post(route('contact.store'), validEnquiry())->assertRedirect(route('contact'));
    }

    $this->post(route('contact.store'), validEnquiry())->assertTooManyRequests();
});

test('the contact page is in the sitemap', function () {
    $this->get(route('sitemap'))->assertSee('/contact', false);
});

test('admins list enquiries, newest first, with search and a status filter', function () {
    $old = ContactEnquiry::factory()->create(['hotel_name' => 'Old Inn', 'created_at' => now()->subDay()]);
    $new = ContactEnquiry::factory()->create(['hotel_name' => 'Fresh Lodge']);
    $done = ContactEnquiry::factory()->closed()->create(['hotel_name' => 'Done Hostel', 'created_at' => now()->subDays(2)]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.enquiries.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/enquiries/index')
            ->has('enquiries.data', 3)
            ->where('enquiries.data.0.id', $new->id)
            ->where('enquiries.data.1.id', $old->id)
            ->where('counts', ['new' => 2, 'contacted' => 0, 'closed' => 1])
        );

    $this->actingAs($admin)
        ->get(route('admin.enquiries.index', ['filter' => ['search' => 'fresh']]))
        ->assertInertia(fn (Assert $page) => $page->has('enquiries.data', 1)->where('enquiries.data.0.id', $new->id));

    $this->actingAs($admin)
        ->get(route('admin.enquiries.index', ['filter' => ['status' => 'closed']]))
        ->assertInertia(fn (Assert $page) => $page->has('enquiries.data', 1)->where('enquiries.data.0.id', $done->id));
});

test('admins open one enquiry', function () {
    $enquiry = ContactEnquiry::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.enquiries.show', $enquiry))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/enquiries/show')
            ->where('enquiry.email', $enquiry->email)
            ->where('enquiry.status.value', 'new')
        );
});

test('admin navigation badges the new enquiries', function () {
    ContactEnquiry::factory()->count(2)->create();
    ContactEnquiry::factory()->closed()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('adminNavigation.1.items.3.title', 'Enquiries')
            ->where('adminNavigation.1.items.3.badge', 2)
        );
});

test('an admin changes the status and it is logged', function () {
    $enquiry = ContactEnquiry::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.enquiries.status.update', $enquiry), ['status' => 'contacted'])
        ->assertRedirect();

    expect($enquiry->fresh()->status)->toBe(ContactEnquiryStatus::Contacted);
    $this->assertDatabaseHas('activity_log', [
        'event' => 'contact-enquiry.status-changed',
        'subject_id' => $enquiry->id,
        'causer_id' => $admin->id,
    ]);
});

test('moving an enquiry to the status it already has changes nothing', function () {
    $enquiry = ContactEnquiry::factory()->contacted()->create();

    expect(app(UpdateContactEnquiryStatus::class)(User::factory()->admin()->create(), $enquiry, ContactEnquiryStatus::Contacted))->toBeFalse();
    $this->assertDatabaseMissing('activity_log', ['event' => 'contact-enquiry.status-changed']);
});

test('an unknown status is refused', function () {
    $enquiry = ContactEnquiry::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.enquiries.status.update', $enquiry), ['status' => 'archived'])
        ->assertSessionHasErrors('status');
});

test('staff and guests cannot reach the enquiries', function () {
    $enquiry = ContactEnquiry::factory()->create();

    $this->get(route('admin.enquiries.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.enquiries.index'))->assertNotFound();
    $this->get(route('admin.enquiries.show', $enquiry))->assertNotFound();
    $this->put(route('admin.enquiries.status.update', $enquiry), ['status' => 'closed'])->assertNotFound();
});

test('an admin permanently deletes an enquiry and the deletion is logged', function () {
    $enquiry = ContactEnquiry::factory()->create();
    $other = ContactEnquiry::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete(route('admin.enquiries.destroy', $enquiry))
        ->assertRedirect(route('admin.enquiries.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Enquiry deleted.']);

    $this->assertModelMissing($enquiry);
    $this->assertModelExists($other);
    $this->assertDatabaseHas('activity_log', [
        'event' => 'contact-enquiry.deleted',
        'subject_id' => $enquiry->id,
        'causer_id' => $admin->id,
    ]);
    $this->get(route('admin.enquiries.show', $enquiry))->assertNotFound();
});

test('deleting an enquiry requires support two factor when enabled', function () {
    config(['estatell.support_require_two_factor' => true]);
    $enquiry = ContactEnquiry::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->from(route('admin.enquiries.index'))
        ->delete(route('admin.enquiries.destroy', $enquiry))
        ->assertRedirect(route('admin.enquiries.index'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    $this->assertModelExists($enquiry);
    $this->assertDatabaseMissing('activity_log', ['event' => 'contact-enquiry.deleted']);
});

test('guests and staff cannot delete enquiries', function () {
    $enquiry = ContactEnquiry::factory()->create();

    $this->delete(route('admin.enquiries.destroy', $enquiry))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())
        ->delete(route('admin.enquiries.destroy', $enquiry))->assertNotFound();

    $this->assertModelExists($enquiry);
    $this->assertDatabaseMissing('activity_log', ['event' => 'contact-enquiry.deleted']);
});
