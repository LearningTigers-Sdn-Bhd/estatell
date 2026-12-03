<?php

use App\Actions\Notifications\PruneNotifications;
use App\Enums\NotificationFeature;
use App\Enums\NotificationType;
use App\Models\BusinessDate;
use App\Models\HiddenNotificationFeature;
use App\Models\NightAudit;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Services\Notifications\NotificationInbox;
use Illuminate\Notifications\DatabaseNotification;

require_once __DIR__.'/../Support/InboxSetup.php';

beforeEach(function () {
    $this->property = Property::factory()->create();
    $this->user = User::factory()->for($this->property)->create();
    $this->inbox = app(NotificationInbox::class);
});

test('every type saved for staff belongs to a feature', function () {
    $types = array_merge(...array_map(fn (NotificationFeature $feature): array => $feature->storedTypes(), NotificationFeature::cases()));

    expect(NotificationType::NightAuditFailed->feature())->toBe(NotificationFeature::NightAudit)
        ->and(NotificationType::NearbyPlaceRemoved->feature())->toBe(NotificationFeature::BookingWebsite)
        ->and(NotificationType::RegistrationCardLink->feature())->toBeNull()
        ->and($types)->toHaveCount(count(array_unique($types)))
        ->and($types)->toContain('pos_low_stock_alert', 'support_access_used')
        ->and($types)->not->toContain('registration_card_link');
});

test('the list shows only rows of properties the user may still open', function () {
    $other = Property::factory()->create();
    $closed = Property::factory()->create();
    PropertyMembership::factory()->create(['user_id' => $this->user->id, 'property_id' => $other->id]);
    PropertyMembership::factory()->create(['user_id' => $this->user->id, 'property_id' => $closed->id, 'deactivated_at' => now()]);

    $home = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->property->code]);
    $second = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $other->code]);
    inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $closed->code]);
    inboxRow($this->user, ['type' => 'support_access_used']);
    inboxRow(User::factory()->for($this->property)->create(), ['type' => 'channel_booking_received', 'property_code' => $this->property->code]);

    expect($this->inbox->visible($this->user)->pluck('id')->all())->toEqualCanonicalizing([$home->id, $second->id]);
});

test('a deactivated user sees nothing', function () {
    $user = User::factory()->for($this->property)->deactivated()->create();
    inboxRow($user, ['type' => 'channel_booking_received', 'property_code' => $this->property->code]);

    expect($this->inbox->visible($user)->count())->toBe(0);
});

test('types outside the staff features never show', function () {
    inboxRow($this->user, ['type' => 'company_link_invitation', 'property_code' => $this->property->code]);
    inboxRow($this->user, ['type' => 'webhook_endpoint_disabled', 'property_code' => $this->property->code]);

    expect($this->inbox->visible($this->user)->count())->toBe(0);
});

test('hidden features leave the list, but required types and Show all keep them', function () {
    HiddenNotificationFeature::factory()->for($this->user)->create(['feature' => NotificationFeature::NightAudit]);
    HiddenNotificationFeature::factory()->for($this->user)->create(['feature' => NotificationFeature::Pos]);
    $code = $this->property->code;

    $completed = inboxRow($this->user, ['type' => 'night_audit_completed', 'property_code' => $code]);
    $failed = inboxRow($this->user, ['type' => 'night_audit_failed', 'property_code' => $code]);
    $lowStock = inboxRow($this->user, ['type' => 'pos_low_stock_alert', 'property_code' => $code]);
    $booking = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code]);

    expect($this->inbox->visible($this->user)->pluck('id')->all())->toEqualCanonicalizing([$failed->id, $lowStock->id, $booking->id])
        ->and($this->inbox->visible($this->user, showHidden: true)->pluck('id')->all())->toEqualCanonicalizing([$completed->id, $failed->id, $lowStock->id, $booking->id]);
});

test('the unread count skips read, archived and hidden rows', function () {
    HiddenNotificationFeature::factory()->for($this->user)->create(['feature' => NotificationFeature::ChannelManager]);
    $code = $this->property->code;

    inboxRow($this->user, ['type' => 'online_booking_received', 'property_code' => $code]);
    inboxRow($this->user, ['type' => 'online_booking_received', 'property_code' => $code], ['read_at' => now()]);
    inboxRow($this->user, ['type' => 'online_booking_received', 'property_code' => $code], ['archived_at' => now()]);
    inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code]);
    inboxRow($this->user, ['type' => 'channel_removal_blocked', 'property_code' => $code]);

    expect($this->inbox->unreadCount($this->user))->toBe(2);
});

test('links are rebuilt on the current host', function (?string $stored, ?string $expected) {
    $row = inboxRow($this->user, ['type' => 'channel_booking_received', 'url' => $stored]);

    expect($this->inbox->link($row))->toBe($expected === null ? null : url($expected));
})->with([
    'old host' => ['http://localhost:8000/p/abc/reservations/5?tab=folio', '/p/abc/reservations/5?tab=folio'],
    'current host' => [fn () => url('/p/abc/night-audit'), '/p/abc/night-audit'],
    'no link' => [null, null],
]);

test('old night audit rows get the property code of their audit', function () {
    $audit = NightAudit::factory()->create(['business_date_id' => BusinessDate::factory()->auditing()->create()->id]);
    $row = inboxRow($this->user, ['type' => 'night_audit_completed', 'night_audit_id' => $audit->id]);
    $other = inboxRow($this->user, ['type' => 'support_access_used']);

    (require database_path('migrations/2026_12_03_130200_add_property_code_to_night_audit_notifications.php'))->up();

    expect($row->fresh()->data['property_code'])->toBe(Property::query()->findOrFail($audit->property_id)->code)
        ->and($other->fresh()->data)->not->toHaveKey('property_code');
});

test('the bell starts at 0: notifications saved before it shipped are marked read, and read ones keep their time', function () {
    $code = $this->property->code;
    $unread = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code]);
    $read = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code], ['read_at' => now()->subDays(3)]);

    (require database_path('migrations/2026_12_03_170000_mark_old_notifications_read.php'))->up();

    expect($unread->fresh()->read_at)->not->toBeNull()
        ->and($read->fresh()->read_at->toDateTimeString())->toBe(now()->subDays(3)->toDateTimeString())
        ->and(app(NotificationInbox::class)->unreadCount($this->user))->toBe(0);
});

test('old notifications are deleted: archived after 90 days, others after a year', function () {
    $code = $this->property->code;
    $archivedLongAgo = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code], ['archived_at' => now()->subDays(91)]);
    $archivedRecently = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code], ['archived_at' => now()->subDays(89), 'created_at' => now()->subDays(200)]);
    $yearOld = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code], ['created_at' => now()->subDays(366)]);
    $recent = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $code], ['created_at' => now()->subDays(364), 'read_at' => now()]);

    expect(app(PruneNotifications::class)())->toBe(2)
        ->and(DatabaseNotification::query()->pluck('id')->all())->toEqualCanonicalizing([$archivedRecently->id, $recent->id])
        ->and(app(PruneNotifications::class)())->toBe(0);
});
