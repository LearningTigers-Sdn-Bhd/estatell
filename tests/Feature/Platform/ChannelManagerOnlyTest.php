<?php

use App\Enums\PropertyProduct;
use App\Features\ChannelManager;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use App\Services\NightAudit\DueAudits;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/** An owner of a live Channel Manager only property, with the Channel Manager on. */
function channelManagerOnlyOwner(): User
{
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create();
    $owner->property->update(['product' => PropertyProduct::ChannelManagerOnly]);
    Feature::for($owner->property)->activate(ChannelManager::class);

    return $owner;
}

test('a Channel Manager only property opens its rates and Channel Manager, and every PMS page answers 404', function () {
    $owner = channelManagerOnlyOwner();
    $code = $owner->property->code;
    $this->actingAs($owner);

    $this->get(route('dashboard', $code))->assertRedirect(route('channel-manager.overview', $code));
    $this->get(route('channel-manager.overview', $code))->assertOk();
    $this->get(route('rates.calendar', $code))->assertOk();
    $this->get(route('settings.room-types.index', $code))->assertOk();
    $this->get(route('front-desk.room-blocks.index', $code))->assertOk();

    foreach (['front-desk.timeline', 'reservations.index', 'night-audit.show', 'guests.index'] as $page) {
        $this->get(route($page, $code))->assertNotFound();
    }
});

test('the sidebar of a Channel Manager only property lists only the pages it opens', function () {
    $owner = channelManagerOnlyOwner();
    $code = $owner->property->code;

    $navigation = $this->actingAs($owner)->get(route('channel-manager.overview', $code))->inertiaProps('navigation');
    $hrefs = collect($navigation['contexts'])->flatMap(fn (array $context) => collect($context['groups'])->flatMap(fn (array $group) => array_column($group['items'], 'href')));

    expect($hrefs)->toContain(route('rates.calendar', $code, false))
        ->not->toContain(route('front-desk.timeline', $code, false))
        ->not->toContain(route('reservations.index', $code, false));
});

test('a full PMS property keeps every page', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create();

    $this->actingAs($owner)->get(route('front-desk.timeline', $owner->property->code))->assertOk();
});

test('a platform admin sets the product, which turns the Channel Manager on and is logged', function () {
    $property = Property::factory()->live()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->from(route('admin.properties.features', $property->code))
        ->put(route('admin.properties.product.update', $property->code), ['product' => 'channel_manager_only'])
        ->assertRedirect(route('admin.properties.features', $property->code));

    expect($property->refresh()->product)->toBe(PropertyProduct::ChannelManagerOnly)
        ->and(Feature::for($property)->active(ChannelManager::class))->toBeTrue()
        ->and(Activity::query()->where('event', 'property.product_changed')->sole()->properties->all())->toBe(['from' => 'full_pms', 'to' => 'channel_manager_only']);

    $this->actingAs(User::factory()->create())->put(route('admin.properties.product.update', $property->code), ['product' => 'full_pms'])->assertNotFound();
});

test('a Channel Manager only property never gets the automatic night audit', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create();
    BusinessDate::factory()->create(['property_id' => $owner->property->id]);
    $owner->property->refresh()->settings->update(['auto_audit_enabled' => true, 'audit_time' => '00:00']);
    $due = fn (): bool => app(DueAudits::class)->get(now()->addDays(2))->contains('id', $owner->property->id);
    $before = $due();

    $owner->property->update(['product' => PropertyProduct::ChannelManagerOnly]);

    expect($before)->toBeTrue()->and($due())->toBeFalse();
});
