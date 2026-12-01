<?php

use App\Enums\DefaultRoleEnum;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

function marketSegmentsUrl(Property $property, ?MarketSegment $segment = null): string
{
    return $segment === null
        ? route('settings.market-segments.index', ['property' => $property->code])
        : route('settings.market-segments.update', ['property' => $property->code, 'marketSegment' => $segment->id]);
}

test('the page lists the active segments first, then by name', function () {
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    MarketSegment::factory()->for($user->property)->create(['name' => 'Leisure']);
    MarketSegment::factory()->for($user->property)->inactive()->create(['name' => 'Crew']);
    MarketSegment::factory()->for($user->property)->create(['name' => 'Corporate']);

    $this->actingAs($user)->get(marketSegmentsUrl($user->property))->assertInertia(fn (Assert $page) => $page
        ->component('settings/market-segments/index')
        ->where('segments', fn ($segments) => collect($segments)->pluck('name')->all() === ['Corporate', 'Leisure', 'Crew']));
});

test('staff add a segment, and a name taken ignoring case is refused', function () {
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    MarketSegment::factory()->for($user->property)->create(['name' => 'Leisure']);

    $this->actingAs($user)->post(marketSegmentsUrl($user->property), ['name' => ' leisure '])
        ->assertSessionHasErrors(['name' => 'Another market segment already uses this name.']);

    $this->post(marketSegmentsUrl($user->property), ['name' => ' Corporate '])
        ->assertRedirect(marketSegmentsUrl($user->property))
        ->assertInertiaFlash('toast.message', 'Corporate added.');

    expect($user->property->marketSegments()->where('name', 'Corporate')->sole()->active)->toBeTrue()
        ->and(Activity::query()->where('event', 'market_segment.created')->count())->toBe(1);
});

test('staff rename a segment and turn it off', function () {
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $segment = MarketSegment::factory()->for($user->property)->create(['name' => 'Leisure']);

    $this->actingAs($user)->put(marketSegmentsUrl($user->property, $segment), ['name' => 'Leisure FIT', 'active' => false])
        ->assertSessionHasNoErrors();

    expect($segment->fresh()->only(['name', 'active']))->toBe(['name' => 'Leisure FIT', 'active' => false])
        ->and(Activity::query()->where('event', 'market_segment.updated')->sole()->properties['changed'])->toBe(['name', 'active']);
});

test('settings need settings.manage, and another property\'s segment is not found', function () {
    $front = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    $owner = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = MarketSegment::factory()->create();

    $this->actingAs($front)->post(marketSegmentsUrl($front->property), ['name' => 'Leisure'])->assertForbidden();
    $this->actingAs($owner)->put(marketSegmentsUrl($owner->property, $other), ['name' => 'Taken'])->assertNotFound();

    expect(MarketSegment::query()->pluck('name')->all())->toBe([$other->name]);
});

test('staff delete a segment that only past bookings have, which keep it, and its name is free again', function () {
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $segment = MarketSegment::factory()->for($user->property)->create(['name' => 'Leisure']);
    $booking = Reservation::factory()->for($user->property)->cancelled()->create(['market_segment_id' => $segment->id]);
    $url = route('settings.market-segments.destroy', ['property' => $user->property->code, 'marketSegment' => $segment->id]);

    $this->actingAs($user)->delete($url)->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Leisure deleted.']);

    expect(MarketSegment::query()->whereKey($segment->id)->exists())->toBeFalse()
        ->and($booking->fresh()->marketSegment->name)->toBe('Leisure')
        ->and(Activity::query()->where('event', 'market_segment.deleted')->count())->toBe(1);

    $this->get(marketSegmentsUrl($user->property))->assertInertia(fn (Assert $page) => $page->has('segments', 0));
    $this->post(marketSegmentsUrl($user->property), ['name' => 'Leisure'])->assertSessionHasNoErrors();
});

test('a segment that an open booking has cannot be deleted, and the page counts its open bookings', function () {
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $segment = MarketSegment::factory()->for($user->property)->create(['name' => 'Leisure']);
    Reservation::factory()->for($user->property)->create(['market_segment_id' => $segment->id]);

    $this->actingAs($user)
        ->delete(route('settings.market-segments.destroy', ['property' => $user->property->code, 'marketSegment' => $segment->id]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Leisure is used by open bookings. Turn it off with Available instead.']);

    expect($segment->fresh())->not->toBeNull();

    $this->get(marketSegmentsUrl($user->property))->assertInertia(fn (Assert $page) => $page->where('segments.0.openBookings', 1));
});

test('deleting a segment needs settings.manage and stays inside the property', function () {
    $front = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    $mine = MarketSegment::factory()->for($front->property)->create();
    $owner = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = MarketSegment::factory()->create();

    $this->actingAs($front)->delete(route('settings.market-segments.destroy', ['property' => $front->property->code, 'marketSegment' => $mine->id]))->assertForbidden();
    $this->actingAs($owner)->delete(route('settings.market-segments.destroy', ['property' => $owner->property->code, 'marketSegment' => $other->id]))->assertNotFound();

    expect(MarketSegment::query()->count())->toBe(2);
});
