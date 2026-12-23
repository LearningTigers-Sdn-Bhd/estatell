<?php

use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = statementProperty();
    $this->manager = User::factory()->for($this->property)->withPermissions([PermissionEnum::SettingsManage])->create();
    $this->page = route('settings.unit-owners.configuration', ['property' => $this->property]);
    $this->store = route('settings.unit-owners.cost-categories.store', ['property' => $this->property]);
    $this->url = fn ($category, $property = null): string => route('settings.unit-owners.cost-categories.update', ['property' => $property ?? $this->property, 'customCostCategory' => $category]);
    $this->actingAs($this->manager);
});

test('a manager adds a category and the page counts its active costs', function () {
    $this->post($this->store, ['name' => '  Pool   care '])->assertRedirect($this->page)->assertInertiaFlash('toast.type', 'success');
    makePropertyCost($this->property, ['category' => 'Pool care']);
    makePropertyCost($this->property, ['category' => 'Pool care', 'archived_at' => now()]);
    makePropertyCost(statementProperty(), ['category' => 'Pool care']);

    $category = $this->property->customCostCategories()->sole();
    $this->get($this->page)->assertInertia(fn (Assert $page) => $page
        ->where('costCategories', [['id' => $category->id, 'name' => 'Pool care', 'costs' => 1]])
        ->has('builtInCostCategories', 14));
    expect(Activity::forSubject($category)->where('event', 'cost-category.created')->count())->toBe(1);
});

test('a category name must be new, short plain text', function (mixed $name) {
    $this->property->customCostCategories()->create(['name' => 'Pool care']);

    $this->post($this->store, ['name' => $name])->assertSessionHasErrors('name');
    expect($this->property->customCostCategories()->count())->toBe(1);
})->with([[''], [str_repeat('a', 61)], [['Garden']], ["Gar\u{202E}den"], ['POOL care'], ['Check-In'], ['check_in']]);

test('two properties can use the same name', function () {
    statementProperty()->customCostCategories()->create(['name' => 'Pool care']);

    $this->post($this->store, ['name' => 'Pool care'])->assertSessionHasNoErrors();
});

test('a rename moves the costs of this property only', function () {
    $category = $this->property->customCostCategories()->create(['name' => 'Pool care']);
    $this->property->customCostCategories()->create(['name' => 'Garden']);
    $active = makePropertyCost($this->property, ['category' => 'Pool care']);
    $archived = makePropertyCost($this->property, ['category' => 'Pool care', 'archived_at' => now()]);
    $foreign = makePropertyCost(statementProperty(), ['category' => 'Pool care']);

    $this->put(($this->url)($category), ['name' => 'garden'])->assertSessionHasErrors('name');
    $this->put(($this->url)($category), ['name' => 'Pool Care'])->assertSessionHasNoErrors();

    expect($category->refresh()->name)->toBe('Pool Care')
        ->and($active->refresh()->category)->toBe('Pool Care')
        ->and($archived->refresh()->category)->toBe('Pool Care')
        ->and($foreign->refresh()->category)->toBe('Pool care')
        ->and(Activity::forSubject($category)->where('event', 'cost-category.renamed')->sole()->getProperty('from'))->toBe('Pool care');
});

test('a category in use cannot be deleted, and archived costs do not block it', function () {
    $category = $this->property->customCostCategories()->create(['name' => 'Pool care']);
    $cost = makePropertyCost($this->property, ['category' => 'Pool care']);

    $this->delete(($this->url)($category))->assertInertiaFlash('toast.type', 'error');
    expect($this->property->customCostCategories()->count())->toBe(1);

    $cost->update(['archived_at' => now()]);
    $this->delete(($this->url)($category))->assertInertiaFlash('toast.type', 'success');
    expect($this->property->customCostCategories()->count())->toBe(0)
        ->and($cost->refresh()->category)->toBe('Pool care');
});

test('a built-in category turned off leaves the cost form but stays on its costs', function () {
    $builtIn = fn (string $category): string => route('settings.unit-owners.cost-categories.built-in', ['property' => $this->property, 'category' => $category]);
    $cost = makePropertyCost($this->property, ['category' => 'laundry']);

    $this->put($builtIn('laundry'), ['active' => false])->assertRedirect($this->page)->assertInertiaFlash('toast.type', 'success');
    $this->put($builtIn('laundry'), ['active' => false])->assertSessionHasNoErrors();
    expect(Activity::forSubject($this->property)->where('event', 'cost-category.built-in-set')->count())->toBe(1);

    $this->get($this->page)->assertInertia(fn (Assert $page) => $page
        ->where('builtInCostCategories.0.hidden', false)
        ->where('builtInCostCategories.1', ['value' => 'laundry', 'label' => 'Laundry', 'hidden' => true]));

    $costs = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();
    $payload = ['name' => 'Linen', 'category' => 'laundry', 'amount' => '10.00', 'recurrence' => 'once', 'starts_on' => '2026-09', 'scope' => 'all_units', 'allocation' => 'equally'];
    $store = route('finance.property-costs.store', ['property' => $this->property]);

    $this->actingAs($costs)->post($store, $payload)->assertSessionHasErrors('category');
    $this->put(route('finance.property-costs.update', ['property' => $this->property, 'propertyCost' => $cost]), $payload)->assertSessionHasNoErrors();
    expect($cost->refresh()->name)->toBe('Linen')->and($cost->category)->toBe('laundry');

    $this->put($builtIn('laundry'), ['active' => true])->assertForbidden();
    $this->actingAs($this->manager)->put($builtIn('laundry'), ['active' => true])->assertSessionHasNoErrors();
    $this->put($builtIn('laundry'), [])->assertSessionHasErrors('active');
    $this->put($builtIn('garden'), ['active' => false])->assertNotFound();

    $this->actingAs($costs)->post($store, $payload)->assertSessionHasNoErrors();
});

test('categories need settings manage, the feature and the right property', function () {
    $category = $this->property->customCostCategories()->create(['name' => 'Pool care']);
    $foreign = statementProperty()->customCostCategories()->create(['name' => 'Garden']);

    $this->put(($this->url)($foreign), ['name' => 'Mine'])->assertNotFound();
    $this->delete(($this->url)($foreign))->assertNotFound();

    $staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsManage])->create();
    $this->actingAs($staff)->post($this->store, ['name' => 'Garden'])->assertForbidden();
    $this->put(($this->url)($category), ['name' => 'Garden'])->assertForbidden();
    $this->delete(($this->url)($category))->assertForbidden();

    Feature::for($this->property)->deactivate(UnitOwners::class);
    $this->actingAs($this->manager)->post($this->store, ['name' => 'Garden'])->assertNotFound();
});
