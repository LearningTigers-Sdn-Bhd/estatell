<?php

use App\Enums\NotificationFeature;
use App\Models\HiddenNotificationFeature;
use App\Models\Property;
use App\Models\User;

require_once __DIR__.'/../Support/InboxSetup.php';

beforeEach(function () {
    $this->property = Property::factory()->create();
    $this->user = User::factory()->for($this->property)->create();
    $this->code = $this->property->code;
});

test('the list returns one tab, 20 rows a page, with the bell count', function () {
    foreach (range(1, 21) as $minutes) {
        inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->code, 'url' => 'http://localhost:8000/p/'.$this->code.'/reservations'], ['created_at' => now()->subMinutes($minutes)]);
    }
    $archived = inboxRow($this->user, ['type' => 'online_booking_received', 'property_code' => $this->code, 'body' => 'Arrival 5 Nov'], ['archived_at' => now()]);

    $first = $this->actingAs($this->user)->getJson(route('account.inbox.index'))
        ->assertOk()
        ->assertJsonCount(20, 'items')
        ->assertJsonPath('unreadCount', 21)
        ->assertJsonPath('items.0.feature', 'channel_manager')
        ->assertJsonPath('items.0.featureIcon', 'waypoints')
        ->assertJsonPath('items.0.tone', 'neutral')
        ->assertJsonPath('items.0.propertyName', $this->property->name)
        ->assertJsonPath('items.0.url', url('/p/'.$this->code.'/reservations'))
        ->assertJsonPath('items.0.read', false);

    $this->getJson(route('account.inbox.index', ['cursor' => $first->json('nextCursor')]))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('nextCursor', null);

    $this->getJson(route('account.inbox.index', ['tab' => 'archived']))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.id', $archived->id)
        ->assertJsonPath('items.0.body', 'Arrival 5 Nov')
        ->assertJsonPath('items.0.archived', true);
});

test('rows that failed or need a check carry their tone', function () {
    inboxRow($this->user, ['type' => 'night_audit_failed', 'property_code' => $this->code], ['created_at' => now()]);
    inboxRow($this->user, ['type' => 'pos_low_stock_alert', 'property_code' => $this->code], ['created_at' => now()->subMinute()]);

    $this->actingAs($this->user)->getJson(route('account.inbox.index'))
        ->assertJsonPath('items.0.tone', 'danger')
        ->assertJsonPath('items.1.tone', 'warning')
        ->assertJsonPath('items.1.feature', 'pos');
});

test('Show all adds the hidden features to the list', function () {
    HiddenNotificationFeature::factory()->for($this->user)->create(['feature' => NotificationFeature::NightAudit]);
    inboxRow($this->user, ['type' => 'night_audit_completed', 'property_code' => $this->code]);

    $this->actingAs($this->user)->getJson(route('account.inbox.index'))->assertJsonCount(0, 'items');
    $this->getJson(route('account.inbox.index', ['show_hidden' => 1]))->assertJsonCount(1, 'items');
});

test('a row is marked read and unread, archived and restored', function () {
    $row = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->code]);
    $this->actingAs($this->user);

    $this->postJson(route('account.inbox.read', $row->id))->assertOk()->assertJsonPath('unreadCount', 0);
    expect($row->fresh()->read_at)->not->toBeNull();

    $this->deleteJson(route('account.inbox.unread', $row->id))->assertOk()->assertJsonPath('unreadCount', 1);
    expect($row->fresh()->read_at)->toBeNull();

    $this->postJson(route('account.inbox.archive', $row->id))->assertOk()->assertJsonPath('unreadCount', 0);
    expect($row->fresh()->archived_at)->not->toBeNull();

    $this->deleteJson(route('account.inbox.restore', $row->id))->assertOk()->assertJsonPath('unreadCount', 1);
    expect($row->fresh()->archived_at)->toBeNull();
});

test('another user\'s row, or one of a property the user lost, returns 404', function () {
    $colleague = User::factory()->for($this->property)->create();
    $theirs = inboxRow($colleague, ['type' => 'channel_booking_received', 'property_code' => $this->code]);
    $lost = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => Property::factory()->create()->code]);
    $this->actingAs($this->user);

    $this->postJson(route('account.inbox.read', $theirs->id))->assertNotFound();
    $this->postJson(route('account.inbox.archive', $lost->id))->assertNotFound();

    expect($theirs->fresh()->read_at)->toBeNull()
        ->and($lost->fresh()->archived_at)->toBeNull();
});

test('mark all read marks only what the list shows', function () {
    HiddenNotificationFeature::factory()->for($this->user)->create(['feature' => NotificationFeature::NightAudit]);
    $shown = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->code]);
    $hidden = inboxRow($this->user, ['type' => 'night_audit_completed', 'property_code' => $this->code]);
    $archived = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->code], ['archived_at' => now()]);

    $this->actingAs($this->user)->postJson(route('account.inbox.read-all'), ['tab' => 'all'])
        ->assertOk()
        ->assertJsonPath('unreadCount', 0);

    expect($shown->fresh()->read_at)->not->toBeNull()
        ->and($hidden->fresh()->read_at)->toBeNull()
        ->and($archived->fresh()->read_at)->toBeNull();
});

test('the feature filter saves hidden features and keeps one offered feature shown', function () {
    $user = User::factory()->for($this->property)->withPermissions(['night-audit.receive-report', 'reservations.manage'])->create();
    $this->actingAs($user);

    $this->putJson(route('account.inbox.features'), ['hidden' => ['night_audit', 'pos']])->assertOk();
    expect($user->hiddenNotificationFeatures()->pluck('feature')->map->value->sort()->values()->all())->toBe(['night_audit', 'pos']);

    $this->putJson(route('account.inbox.features'), ['hidden' => ['pos']])->assertOk();
    expect($user->hiddenNotificationFeatures()->pluck('feature')->map->value->all())->toBe(['pos']);

    $this->putJson(route('account.inbox.features'), ['hidden' => ['night_audit', 'company_portal']])->assertUnprocessable();
    $this->putJson(route('account.inbox.features'), ['hidden' => ['not_a_feature']])->assertJsonValidationErrors('hidden.0');

    expect($user->hiddenNotificationFeatures()->pluck('feature')->map->value->all())->toBe(['pos']);
});

test('the first page carries the filter with the hidden unread count', function () {
    $user = User::factory()->for($this->property)->withPermissions(['night-audit.receive-report'])->create();
    HiddenNotificationFeature::factory()->for($user)->create(['feature' => NotificationFeature::NightAudit]);
    inboxRow($user, ['type' => 'night_audit_completed', 'property_code' => $this->code]);
    inboxRow($user, ['type' => 'night_audit_exceptions', 'property_code' => $this->code], ['read_at' => now()]);
    inboxRow($user, ['type' => 'night_audit_failed', 'property_code' => $this->code]);

    $this->actingAs($user)->getJson(route('account.inbox.index'))
        ->assertJsonPath('filter.hiddenUnreadCount', 1)
        ->assertJsonPath('filter.features.0.value', 'night_audit')
        ->assertJsonPath('filter.features.0.icon', 'moon')
        ->assertJsonPath('filter.features.0.hidden', true);
});

test('admins have no bell', function () {
    $this->actingAs(User::factory()->admin()->create())->getJson(route('account.inbox.count'))->assertNotFound();
});

test('support viewing as staff can read the list but not change it', function () {
    $row = inboxRow($this->user, ['type' => 'channel_booking_received', 'property_code' => $this->code]);
    $support = User::factory()->admin()->create();

    $this->actingAs($this->user)->withSession(['impersonation' => [
        'support_user_id' => $support->id,
        'user_id' => $this->user->id,
        'property_id' => $this->property->id,
        'started_at' => now()->toIso8601String(),
    ]]);

    $this->getJson(route('account.inbox.index'))->assertOk()->assertJsonCount(1, 'items');
    $this->getJson(route('account.inbox.count'))->assertOk()->assertJsonPath('unreadCount', 1);
    $this->postJson(route('account.inbox.read', $row->id))->assertForbidden();
    $this->postJson(route('account.inbox.read-all'))->assertForbidden();
    $this->putJson(route('account.inbox.features'), ['hidden' => ['pos']])->assertForbidden();

    expect($row->fresh()->read_at)->toBeNull()
        ->and($this->user->hiddenNotificationFeatures()->count())->toBe(0);
});
