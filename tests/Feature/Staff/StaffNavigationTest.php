<?php

use App\Enums\PermissionEnum;
use App\Features\AiAssistant;
use App\Features\Facilities;
use App\Features\Transportation;
use App\Features\UnitOwners;
use App\Models\BusinessDate;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/NavigationHelpers.php';

test('owners get every staff context in menu order with the active context from the route', function () {
    $staff = User::factory()->owner()->create();
    $code = $staff->property->code;

    $this->actingAs($staff)
        ->get(route('dashboard', $code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.active', 'front-desk')
            ->where('navigation.contexts', fn ($contexts) => collect($contexts)->pluck('key')->all() === ['front-desk', 'products', 'finance', 'reports', 'activity-log', 'settings'])
            ->where('navigation.contexts.0.href', "/p/{$code}/dashboard")
            ->where('navigation.contexts.0.groups.0.items.0.active', true)
            ->where('navigation.contexts.1.href', "/p/{$code}/settings/room-types")
            ->where('navigation.contexts.2.href', "/p/{$code}/finance/city-ledger/companies")
            ->where('navigation.contexts.3.href', "/p/{$code}/reports/guest-list")
            ->where('navigation.contexts.4.href', "/p/{$code}/reports/activity-log")
            ->where('navigation.contexts.5.href', "/p/{$code}/settings/profile")
            ->where('navigation.contexts.5.groups.0.items.0.active', false)
        );
});

test('the details item stays active on every settings tab', function (string $routeName) {
    $staff = User::factory()->owner()->create();

    $this->actingAs($staff)
        ->get(route($routeName, $staff->property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.active', 'settings')
            ->where('navigation.contexts.0.groups.0.items.0.active', false)
            ->where('navigation.contexts.5.groups.0.items.0', [
                'title' => 'Details',
                'href' => '/p/'.$staff->property->code.'/settings/profile',
                'icon' => 'building',
                'external' => false,
                'active' => true,
                'action' => null,
                'badge' => null,
            ])
        );
})->with(['settings.profile', 'settings.business', 'settings.edit', 'settings.operations', 'settings.support']);

test('staff keep their property navigation on account pages with no active context', function () {
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get(route('account.profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.active', null)
            ->where('navigation.contexts.0.href', '/p/'.$staff->property->code.'/dashboard')
        );
});

test('admins and staff of suspended properties get no staff navigation', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('account.profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('navigation', null));

    $staff = User::factory()->for(Property::factory()->suspended())->create();

    $this->actingAs($staff)
        ->get(route('property.suspended', $staff->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('navigation', null));
});

test('front desk navigation puts house status under rooms, Boat Trips under reservations, requests under guest services, and no Boat manifest entry', function () {
    $staff = User::factory()->owner()->create();
    $code = $staff->property->code;

    $this->actingAs($staff)
        ->get(route('dashboard', $code))
        ->assertInertia(function (Assert $page) use ($code) {
            expect(collect(navGroup($page, 'front-desk', 'Rooms')['items'])->pluck('title')->all())->toBe(['Room blocks', 'Housekeeping', 'House status'])
                ->and(navItem($page, 'front-desk', 'House status'))->toMatchArray([
                    'href' => "/p/{$code}/reports/house-status",
                    'icon' => 'layout-grid',
                ])
                ->and(collect(navGroup($page, 'front-desk', 'Reservations')['items'])->pluck('title')->all())->toBe(['All reservations'])
                ->and(collect(navGroup($page, 'front-desk', 'Guest Services')['items'])->pluck('title')->all())->toBe(['Guests', 'Requests']);
        });

    Feature::for($staff->property)->activate(Transportation::class, ['boat']);

    $this->actingAs($staff)
        ->get(route('dashboard', $code))
        ->assertInertia(function (Assert $page) use ($code) {
            expect(collect(navGroup($page, 'front-desk', 'Reservations')['items'])->pluck('title')->all())->toBe(['All reservations', 'Boat Trips'])
                ->and(navItem($page, 'front-desk', 'Boat Trips'))->toMatchArray([
                    'href' => "/p/{$code}/boats",
                    'icon' => 'ship',
                ])
                ->and(collect(navGroup($page, 'front-desk', 'Rooms')['items'])->pluck('title')->all())->toBe(['Room blocks', 'Housekeeping', 'House status'])
                ->and(navItem($page, 'front-desk', 'Boat manifest'))->toBeNull();
        });
});

test('front desk navigation names non-room reservations and chat handovers when their features are on', function () {
    $staff = User::factory()->owner()->create();
    Feature::for($staff->property)->activate([AiAssistant::class, Facilities::class]);
    $code = $staff->property->code;

    $this->actingAs($staff)
        ->get(route('dashboard', $code))
        ->assertInertia(function (Assert $page) use ($code) {
            $groups = collect($page->toArray()['props']['navigation']['contexts'][0]['groups']);
            $reservations = $groups->firstWhere('label', 'Reservations');
            $guestServices = $groups->firstWhere('label', 'Guest Services');

            expect(collect($reservations['items'])->pluck('title')->all())->toBe(['All reservations', 'All non-room reservations'])
                ->and($reservations['items'][1]['href'])->toBe("/p/{$code}/events")
                ->and(collect($guestServices['items'])->pluck('title')->all())->toBe(['Guests', 'Requests', 'Chat handovers'])
                ->and($guestServices['items'][2]['href'])->toBe("/p/{$code}/ai-chats");
        });
});

test('house status and Boat Trips keep front-desk navigation context and mark their items active', function () {
    $staff = User::factory()->owner()->create();
    $property = $staff->property;
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id, 'date' => '2026-10-20']);
    Feature::for($property)->activate(Transportation::class, ['boat']);
    $code = $property->code;

    $this->actingAs($staff)
        ->get(route('reports.house-status', $code))
        ->assertInertia(function (Assert $page) {
            $rooms = collect($page->toArray()['props']['navigation']['contexts'][0]['groups'])->firstWhere('label', 'Rooms');
            $houseStatusItem = collect($rooms['items'])->firstWhere('title', 'House status');

            expect($page->toArray()['props']['navigation']['active'])->toBe('front-desk')
                ->and($houseStatusItem['active'])->toBeTrue();
        });

    $this->actingAs($staff)
        ->get(route('boats.index', $code))
        ->assertInertia(function (Assert $page) {
            expect($page->toArray()['props']['navigation']['active'])->toBe('front-desk')
                ->and(navGroup($page, 'front-desk', 'Reservations')['items'][1])->toMatchArray(['title' => 'Boat Trips', 'active' => true]);
        });
});

test('the menu split puts products, finance setup and settings items in their own groups', function () {
    $staff = User::factory()->owner()->create();
    $property = $staff->property;
    PropertySetting::factory()->for($property)->create();
    Feature::for($property)->activate([Facilities::class, AiAssistant::class]);
    Feature::for($property)->activate(Transportation::class, ['boat']);

    $this->actingAs($staff)
        ->get(route('dashboard', $property->code))
        ->assertInertia(function (Assert $page) {
            $titles = fn (string $context, string $label): array => collect(navGroup($page, $context, $label)['items'] ?? [])->pluck('title')->all();
            $labels = fn (string $context): array => collect(collect($page->toArray()['props']['navigation']['contexts'])->firstWhere('key', $context)['groups'])->pluck('label')->all();

            expect($labels('front-desk'))->toBe(['Overview', 'Reservations', 'Guest Services', 'Rooms', 'Operations'])
                ->and($labels('products'))->toBe(['Rooms', 'Rates', 'Extras', 'Billing'])
                ->and($titles('products', 'Rooms'))->toBe(['Room types', 'Rooms'])
                ->and($titles('products', 'Rates'))->toBe(['Rate plans', 'Room revenue', 'Discounts'])
                ->and($titles('products', 'Extras'))->toBe(['Charge items', 'Facilities', 'Activities', 'Transportation'])
                ->and($titles('products', 'Billing'))->toBe(['Taxes', 'Payment methods'])
                ->and($titles('finance', 'Setup'))->toBe(['Bank accounts', 'Agent payments'])
                ->and($labels('settings'))->toBe(['Property', 'Guest experience', 'Documents', 'Distribution', 'Team', 'Integrations', 'System'])
                ->and($titles('settings', 'Property'))->toBe(['Details'])
                ->and($titles('settings', 'Guest experience'))->toBe(['Emails'])
                ->and($titles('settings', 'Integrations'))->toBe(['AI assistant'])
                ->and($titles('settings', 'Distribution'))->toBe(['Booking sources', 'Market segments'])
                ->and($titles('reports', 'Audit'))->toBe(['Night audit history'])
                ->and($titles('activity-log', 'Property'))->toBe(['Changelogs', 'Sent emails']);
        });
});

test('pages keep their settings routes but open in their new context', function (string $routeName, string $context, string $title) {
    $staff = User::factory()->owner()->create();
    PropertySetting::factory()->for($staff->property)->create();
    BusinessDate::factory()->create(['property_id' => $staff->property_id, 'date' => '2026-10-14']);

    $this->actingAs($staff)
        ->get(route($routeName, $staff->property->code))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('navigation.active', $context)
            ->tap(fn (Assert $page) => expect(navItem($page, $context, $title)['active'])->toBeTrue()));
})->with([
    'property changelogs' => ['reports.activity-log', 'activity-log', 'Changelogs'],
    'sent emails' => ['reports.sent-emails', 'activity-log', 'Sent emails'],
    'room types' => ['settings.room-types.index', 'products', 'Room types'],
    'agent payments' => ['settings.agent-payments.edit', 'finance', 'Agent payments'],
    'booking sources' => ['settings.booking-sources.index', 'settings', 'Booking sources'],
]);

test('the owners area holds every unit owner page and opens for their routes', function (string $routeName, string $title) {
    $staff = User::factory()->owner()->create();
    PropertySetting::factory()->for($staff->property)->create();
    BusinessDate::factory()->create(['property_id' => $staff->property_id, 'date' => '2026-10-14']);
    Feature::for($staff->property)->activate(UnitOwners::class);

    $this->actingAs($staff)
        ->get(route($routeName, $staff->property->code))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($title) {
            $contexts = collect($page->toArray()['props']['navigation']['contexts']);
            $items = collect($contexts->firstWhere('key', 'unit-owners')['groups'])->flatMap(fn (array $group): array => $group['items']);

            expect($page->toArray()['props']['navigation']['active'])->toBe('unit-owners')
                ->and($contexts->pluck('key')->all())->toBe(['front-desk', 'products', 'unit-owners', 'finance', 'reports', 'activity-log', 'settings'])
                ->and($items->pluck('title')->all())->toBe(['Unit owners', 'Statements', 'Property costs', 'Configuration'])
                ->and($items->where('active', true)->pluck('title')->all())->toBe([$title])
                ->and(navGroup($page, 'finance', 'Unit owners'))->toBeNull()
                ->and(navItem($page, 'settings', 'Unit owners'))->toBeNull();
        });
})->with([
    'owners' => ['settings.unit-owners.index', 'Unit owners'],
    'statements' => ['finance.owner-statements.index', 'Statements'],
    'property costs' => ['finance.property-costs.index', 'Property costs'],
    'configuration' => ['settings.unit-owners.configuration', 'Configuration'],
]);

test('staff who only view owner statements get the owners area without the setup pages', function () {
    $property = Property::factory()->create();
    Feature::for($property)->activate(UnitOwners::class);
    $staff = User::factory()->for($property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();

    $this->actingAs($staff)
        ->get(route('account.profile.edit'))
        ->assertInertia(function (Assert $page) use ($property) {
            $area = collect($page->toArray()['props']['navigation']['contexts'])->firstWhere('key', 'unit-owners');

            expect($area['href'])->toBe("/p/{$property->code}/finance/owner-statements")
                ->and(collect($area['groups'])->flatMap(fn (array $group): array => $group['items'])->pluck('title')->all())->toBe(['Statements', 'Property costs']);
        });
});
