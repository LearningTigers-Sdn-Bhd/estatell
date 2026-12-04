<?php

require_once __DIR__.'/../Support/GroupSetup.php';

use App\Enums\DefaultRoleEnum;
use App\Enums\PermissionEnum;
use App\Enums\ThemePackage;
use App\Models\Property;
use App\Models\PropertyAppearanceSetting;
use App\Models\PropertySetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

/** An owner whose property has finished its basics, so the Details page shows its tabs. */
function appearanceOwner(): User
{
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create();

    return $owner;
}

test('the Appearance tab shows the default package while the property has saved none', function () {
    $owner = appearanceOwner();

    $this->actingAs($owner)
        ->get(route('settings.appearance', $owner->property->code))
        ->assertOk()
        ->assertDontSee('data-base=', false)
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/edit')
            ->where('tab', 'appearance')
            ->where('selectedThemePackage', 'estatell')
            ->where('themePackage', null)
            ->where('themePackages', fn ($packages) => collect($packages)->pluck('value')->all() === array_column(ThemePackage::cases(), 'value'))
            ->where('themePackages.1', [
                'value' => 'ocean',
                'label' => 'Ocean',
                'description' => 'Zinc · Blue',
                'baseColor' => 'zinc',
                'themeColor' => 'blue',
                'highContrast' => false,
            ]));

    expect(PropertyAppearanceSetting::query()->exists())->toBeFalse();
});

test('an owner saves a package, and staff pages use its colours', function () {
    $owner = appearanceOwner();
    $property = $owner->property;

    $this->actingAs($owner)
        ->put(route('settings.appearance.update', $property->code), ['theme_package' => 'ocean'])
        ->assertRedirect(route('settings.appearance', $property->code))
        ->assertSessionHasNoErrors();

    expect($property->appearanceSetting()->sole()->theme_package)->toBe(ThemePackage::Ocean)
        ->and(Activity::query()->where('event', 'appearance_settings.updated')->count())->toBe(1);

    $this->get(route('settings.appearance', $property->code))
        ->assertSee('data-base="zinc" data-theme="blue"', false)
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedThemePackage', 'ocean')
            ->where('themePackage.baseColor', 'zinc')
            ->where('themePackage.themeColor', 'blue'));
});

test('an Inertia save answers with a full page load that keeps the toast', function () {
    $owner = appearanceOwner();
    $property = $owner->property;

    $this->actingAs($owner)
        ->withHeaders(['X-Inertia' => 'true'])
        ->put(route('settings.appearance.update', $property->code), ['theme_package' => 'mist'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('settings.appearance', $property->code))
        ->assertInertiaFlash('toast.message', 'Theme saved.');

    expect($property->appearanceSetting()->sole()->theme_package)->toBe(ThemePackage::Mist);
});

test('High contrast adds data-contrast on top of its base and theme', function () {
    $owner = appearanceOwner();
    $property = $owner->property;
    PropertyAppearanceSetting::factory()->for($property)->create(['theme_package' => ThemePackage::HighContrast]);

    $this->actingAs($owner)
        ->get(route('settings.appearance', $property->code))
        ->assertSee('data-base="neutral" data-theme="emerald"', false)
        ->assertSee('data-contrast="high"', false)
        ->assertInertia(fn (Assert $page) => $page->where('themePackage.highContrast', true));

    $property->appearanceSetting->update(['theme_package' => ThemePackage::Rose]);

    $this->get(route('settings.appearance', $property->code))
        ->assertSee('data-base="stone" data-theme="pink"', false)
        ->assertDontSee('data-contrast=', false);
});

test('the shared theme package is null for the default and on pages outside the property', function () {
    $owner = appearanceOwner();
    $property = $owner->property;

    $this->actingAs($owner)
        ->get(route('settings.appearance', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('themePackage', null));

    PropertyAppearanceSetting::factory()->for($property)->create(['theme_package' => ThemePackage::Dusk]);

    $this->get(route('settings.appearance', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('themePackage.baseColor', 'mauve'));

    $this->get(route('account.appearance.edit'))
        ->assertOk()
        ->assertDontSee('data-base=', false)
        ->assertInertia(fn (Assert $page) => $page->where('themePackage', null));
});

test('the switcher sends each property its own theme package for the initials square', function () {
    $setup = groupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Manager);
    PropertyAppearanceSetting::factory()->for($setup['sepilok'])->create(['theme_package' => ThemePackage::Ocean]);

    $this->actingAs($setup['manager'])
        ->get(route('dashboard', $setup['kinabatangan']->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('property.themePackage.value', 'estatell')
            ->where('property.themePackage.baseColor', 'olive')
            ->where('propertySwitcher.0.code', $setup['sepilok']->code)
            ->where('propertySwitcher.0.themePackage.baseColor', 'zinc')
            ->where('propertySwitcher.0.themePackage.themeColor', 'blue'));
});

test('saving the same package writes and logs nothing', function () {
    $owner = appearanceOwner();
    PropertyAppearanceSetting::factory()->for($owner->property)->create(['theme_package' => ThemePackage::Sand]);

    $this->actingAs($owner)
        ->put(route('settings.appearance.update', $owner->property->code), ['theme_package' => 'sand'])
        ->assertSessionHasNoErrors();

    expect(Activity::query()->where('event', 'appearance_settings.updated')->exists())->toBeFalse();
});

test('an unknown or missing package is refused', function (array $payload) {
    $owner = appearanceOwner();

    $this->actingAs($owner)
        ->put(route('settings.appearance.update', $owner->property->code), $payload)
        ->assertSessionHasErrors('theme_package');

    expect(PropertyAppearanceSetting::query()->exists())->toBeFalse();
})->with([
    'unknown' => [['theme_package' => 'crimson']],
    'missing' => [[]],
]);

test('staff without settings.manage cannot open or change the tab', function () {
    $property = appearanceOwner()->property;
    $clerk = User::factory()->for($property)->withPermissions([PermissionEnum::FrontDeskView])->create();

    $this->actingAs($clerk)->get(route('settings.appearance', $property->code))->assertForbidden();
    $this->put(route('settings.appearance.update', $property->code), ['theme_package' => 'ocean'])->assertForbidden();

    expect(PropertyAppearanceSetting::query()->exists())->toBeFalse();
});

test('another property cannot be changed', function () {
    $owner = appearanceOwner();
    $other = Property::factory()->create();

    $this->actingAs($owner)
        ->put(route('settings.appearance.update', $other->code), ['theme_package' => 'ocean'])
        ->assertNotFound();

    expect(PropertyAppearanceSetting::query()->exists())->toBeFalse();
});
