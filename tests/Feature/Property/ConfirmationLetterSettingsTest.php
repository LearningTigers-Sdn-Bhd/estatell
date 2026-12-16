<?php

use App\Actions\Reservations\SeedConfirmationLetterLayout;
use App\Enums\ConfirmationLetterBlock;
use App\Enums\ConfirmationLetterTitle;
use App\Enums\DefaultRoleEnum;
use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PrintingSetup.php';
require_once __DIR__.'/../Support/NavigationHelpers.php';

/**
 * The save payload: today's layout, with the given visibilities and order.
 *
 * @param  array<string, bool>  $visible
 * @param  list<string>|null  $order
 * @return array<string, mixed>
 */
function letterLayoutPayload(Property $property, array $visible = [], ?array $order = null, string $title = 'confirmation_letter'): array
{
    $rows = $property->confirmationLetterBlocks()->orderBy('position')->get();

    return [
        'title' => $title,
        'blocks' => [...$rows->mapWithKeys(fn ($row): array => [$row->block->value => $row->visible])->all(), ...$visible],
        'order' => $order ?? $rows->map(fn ($row): string => $row->block->value)->all(),
    ];
}

test('new properties get the letter title and all thirteen blocks in their default order and visibility', function () {
    [, $property] = printingProperty();
    $rows = $property->confirmationLetterBlocks()->orderBy('position')->get();

    expect($property->confirmationLetterSetting->title)->toBe(ConfirmationLetterTitle::ConfirmationLetter)
        ->and($rows->pluck('block')->all())->toBe(ConfirmationLetterBlock::cases())
        ->and($rows->mapWithKeys(fn ($row): array => [$row->block->value => $row->visible])->filter(fn (bool $visible): bool => ! $visible)->keys()->all())
        ->toBe(['rate_plan', 'balance_due', 'payment_details']);
});

test('seeding the layout again keeps the saved rows and adds a missing block at the end', function () {
    [, $property] = printingProperty();
    $property->confirmationLetterBlocks()->where('block', 'rooms')->update(['visible' => false]);
    $property->confirmationLetterBlocks()->where('block', 'payment_details')->delete();

    app(SeedConfirmationLetterLayout::class)($property);

    $rows = $property->confirmationLetterBlocks()->orderBy('position')->get();

    expect($rows)->toHaveCount(14)
        ->and($rows->last()->block)->toBe(ConfirmationLetterBlock::PaymentDetails)
        ->and($rows->firstWhere('block', ConfirmationLetterBlock::Rooms)->visible)->toBeFalse()
        ->and($property->confirmationLetterSetting()->count())->toBe(1);
});

test('the migrations give an existing property its letter settings, blocks and default letter', function () {
    $property = Property::factory()->create(['type' => PropertyType::Resort, 'country_code' => 'MY']);
    $letters = fn () => $property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter);
    $room = require database_path('migrations/2026_12_02_231805_add_letter_document_to_room_types_table.php');
    $settings = require database_path('migrations/2026_12_02_233021_create_confirmation_letter_settings_tables.php');
    $settings->down();
    $room->down();

    $room->up();
    $settings->up();

    expect($property->confirmationLetterSetting()->count())->toBe(1)
        ->and($property->confirmationLetterBlocks()->count())->toBe(14)
        ->and($letters()->where('is_default', true)->count())->toBe(1)
        ->and($letters()->sole()->versions()->count())->toBeGreaterThan(0);
});

test('the back-fill puts Main guest right after Rooms, shown, and keeps the saved order', function () {
    [, $property] = printingProperty();
    $order = fn (): array => $property->confirmationLetterBlocks()->orderBy('position')->get()->map(fn ($row): string => $row->block->value)->all();
    $before = $order();
    $property->confirmationLetterBlocks()->where('block', 'main_guest')->delete();
    $migration = require database_path('migrations/2026_12_03_090000_add_main_guest_to_confirmation_letter_blocks.php');

    $migration->up();
    $migration->up();

    expect($order())->toBe($before)
        ->and($property->confirmationLetterBlocks()->where('block', 'main_guest')->sole()->visible)->toBeTrue();
});

test('the database refuses a hidden Stay dates block', function () {
    [, $property] = printingProperty();

    $property->confirmationLetterBlocks()->where('block', 'stay_dates')->update(['visible' => false]);
})->throws(QueryException::class, 'confirmation_letter_blocks_stay_dates_visible_check');

test('the layout tab sends the title, the blocks in order and the sidebar item', function () {
    [$owner, $property] = printingProperty();

    $this->actingAs($owner)
        ->get(printSettingsUrl($property, 'confirmation-letter'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/confirmation-letter/layout')
            ->where('title', 'confirmation_letter')
            ->has('titles', 3)
            ->has('blocks', 14)
            ->where('blocks.1.block', 'stay_dates')
            ->where('blocks.1.locked', true)
            ->where('blocks.2.parent', 'stay_dates')
            ->where('blocks.9.price', true)
            ->where('print.font', 'office')
            ->where('sampleDocument.profile.name', $property->name)
            ->where('sampleDocument.currency', 'MYR')
            ->where('navigation.active', 'settings')
            ->tap(fn (Assert $page) => expect(navItem($page, 'settings', 'Confirmation letter')['active'])->toBeTrue()));
});

test('saving stores the title, the visibilities and the order, and logs only a real change', function () {
    [$owner, $property] = printingProperty();
    $order = ['recipient', 'rooms', 'main_guest', 'rate_plan', 'inclusions', 'stay_dates', 'check_in_out_times', 'external_reference', 'itinerary', 'total_price', 'deposit_paid', 'balance_due', 'payment_details', 'cancellation_policy'];

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'confirmation-letter'), letterLayoutPayload($property, ['balance_due' => true, 'recipient' => false], $order, 'reservation_confirmation'))
        ->assertRedirect(printSettingsUrl($property, 'confirmation-letter'));

    $rows = $property->confirmationLetterBlocks()->orderBy('position')->get();

    expect($property->confirmationLetterSetting->refresh()->title)->toBe(ConfirmationLetterTitle::ReservationConfirmation)
        ->and($rows->map(fn ($row): string => $row->block->value)->all())->toBe($order)
        ->and($rows->firstWhere('block', ConfirmationLetterBlock::BalanceDue)->visible)->toBeTrue()
        ->and($rows->firstWhere('block', ConfirmationLetterBlock::Recipient)->visible)->toBeFalse()
        ->and(Activity::query()->where('event', 'confirmation_letter_layout.updated')->count())->toBe(1);

    $this->put(printSettingsUrl($property, 'confirmation-letter'), letterLayoutPayload($property, [], null, 'reservation_confirmation'));

    expect(Activity::query()->where('event', 'confirmation_letter_layout.updated')->count())->toBe(1);
});

test('saving refuses a hidden Stay dates, a block out of its section and a block away from its parent', function (array $visible, ?array $order) {
    [$owner, $property] = printingProperty();
    $before = $property->confirmationLetterBlocks()->orderBy('position')->pluck('visible', 'block')->all();

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'confirmation-letter'), letterLayoutPayload($property, $visible, $order, 'confirmation_letter'))
        ->assertRedirect(printSettingsUrl($property, 'confirmation-letter'))
        ->assertInertiaFlash('toast.type', 'error');

    expect($property->confirmationLetterBlocks()->orderBy('position')->pluck('visible', 'block')->all())->toBe($before)
        ->and($property->confirmationLetterSetting->refresh()->title)->toBe(ConfirmationLetterTitle::ConfirmationLetter)
        ->and(Activity::query()->where('event', 'confirmation_letter_layout.updated')->count())->toBe(0);
})->with([
    'stay dates hidden' => [['stay_dates' => false], null],
    'footer block in the box' => [[], ['recipient', 'cancellation_policy', 'stay_dates', 'check_in_out_times', 'rooms', 'main_guest', 'rate_plan', 'inclusions', 'external_reference', 'itinerary', 'total_price', 'deposit_paid', 'balance_due', 'payment_details']],
    'times away from the dates' => [[], ['recipient', 'stay_dates', 'rooms', 'check_in_out_times', 'main_guest', 'rate_plan', 'inclusions', 'external_reference', 'itinerary', 'total_price', 'deposit_paid', 'balance_due', 'cancellation_policy', 'payment_details']],
]);

test('saving needs every block once', function () {
    [$owner, $property] = printingProperty();
    $payload = letterLayoutPayload($property);
    unset($payload['blocks']['rooms']);
    $payload['order'][1] = 'recipient';

    $this->actingAs($owner)
        ->put(printSettingsUrl($property, 'confirmation-letter'), $payload)
        ->assertSessionHasErrors(['blocks.rooms', 'order.1']);
});

test('the layout routes need settings.manage and the property', function () {
    [$owner, $property] = printingProperty();
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create(['property_id' => $property->id]);
    $other = Property::factory()->create();

    $this->actingAs($frontDesk)->get(printSettingsUrl($property, 'confirmation-letter'))->assertForbidden();
    $this->actingAs($frontDesk)->put(printSettingsUrl($property, 'confirmation-letter'), letterLayoutPayload($property))->assertForbidden();
    $this->actingAs($owner)->get(printSettingsUrl($other, 'confirmation-letter'))->assertNotFound();
});
