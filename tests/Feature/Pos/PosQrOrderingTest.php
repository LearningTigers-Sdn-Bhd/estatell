<?php

use App\Actions\Pos\BatchCreatePosTables;
use App\Actions\Pos\CreatePosOrder;
use App\Actions\Pos\IssueRoomQrSession;
use App\Actions\Pos\IssueTableQrSession;
use App\Actions\Pos\RevokeRoomQrSessions;
use App\Actions\Pos\SavePosComboSlots;
use App\Actions\Pos\SavePosFloor;
use App\Actions\Pos\SavePosItem;
use App\Actions\Pos\SavePosKitchenRouting;
use App\Actions\Pos\SavePosModifierGroup;
use App\Actions\Pos\SettlePosOrder;
use App\Actions\Pos\UpdateOutletItemAvailability;
use App\Actions\Property\UploadPropertyLogo;
use App\Data\Pos\PosItemInputData;
use App\Data\Pos\PosItemVariantInputData;
use App\Data\Pos\PosModifierGroupInputData;
use App\Data\Pos\PosModifierOptionInputData;
use App\Enums\PosAvailability;
use App\Enums\PosKitchenStatus;
use App\Enums\PosOperationMode;
use App\Enums\PosOrderLineKind;
use App\Enums\PosOrderSource;
use App\Enums\PosOrderStatus;
use App\Enums\PosQrSessionKind;
use App\Enums\PosShiftStatus;
use App\Enums\UnitStatus;
use App\Features\Pos;
use App\Models\Guest;
use App\Models\PosKitchenStation;
use App\Models\PosOrder;
use App\Models\PosQrSession;
use App\Models\PosTable;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\UnitGuest;
use App\Models\User;
use App\Services\Pos\KitchenDisplay;
use App\Services\Pos\QrSessionState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

require_once __DIR__.'/../Support/PosOrderSetup.php';

beforeEach(fn () => Cache::flush());

/** A table A01 on an Indoor floor of the outlet, and a manager who can issue and sell. */
function posQrTableSetup(): array
{
    $s = posOrderSetup();
    $floor = app(SavePosFloor::class)($s['manager'], $s['property'], $s['outlet'], null, 'Indoor')->model;
    app(BatchCreatePosTables::class)($s['manager'], $s['property'], $floor, 'a', 1, 4, 4);

    return [...$s, 'table' => PosTable::query()->where('pos_floor_id', $floor->id)->where('code', 'A01')->sole()];
}

/** An open check on the table, the way the register opens one. */
function posQrTableOrder(array $s, PosTable $table): PosOrder
{
    return app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 2, null, $table)->model;
}

/** A checked-in unit with a primary guest called Aisha Rahman, and its room PIN. */
function posQrRoomSetup(): array
{
    $s = posOrderSetup();
    $guest = Guest::factory()->create(['property_id' => $s['property']->id, 'full_name' => 'Aisha Rahman']);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $s['unit']->id, 'guest_id' => $guest->id]);
    $pin = app(IssueRoomQrSession::class)($s['property']->id, $s['unit']->id);
    $session = PosQrSession::query()->where('kind', PosQrSessionKind::Room->value)->whereNull('revoked_at')->sole();

    return [...$s, 'pin' => $pin, 'session' => $session];
}

it('issues one live table link at a time, and settling the last open check revokes it', function () {
    $s = posQrTableSetup();
    $issue = app(IssueTableQrSession::class);

    $first = $issue($s['manager'], $s['property'], $s['table'])->model;
    $second = $issue($s['manager'], $s['property'], $s['table'])->model;
    $order = posQrTableOrder($s, $s['table']);
    posAddLine($s, $order, $s['steak']);
    app(SettlePosOrder::class)($s['manager'], $s['property'], $order->refresh(), [posCash($order->refresh()->grand_total, '200.00')]);

    expect($first->refresh()->revoked_at)->not->toBeNull()
        ->and($second->refresh()->revoked_at)->not->toBeNull()
        ->and(strlen($second->token))->toBe(32);
});

it('keeps the table link alive while another check of the table is still open', function () {
    $s = posQrTableSetup();
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $settled = posQrTableOrder($s, $s['table']);
    posAddLine($s, $settled, $s['steak']);
    posQrTableOrder($s, $s['table']);
    app(SettlePosOrder::class)($s['manager'], $s['property'], $settled->refresh(), [posCash($settled->refresh()->grand_total, '200.00')]);

    expect($link->refresh()->revoked_at)->toBeNull();
});

it('shows the menu of a live table link, and nothing for an unknown token', function () {
    $s = posQrTableSetup();
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;

    $this->get(route('qr.table.show', $link->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('qr/table')
            ->where('status', 'active')
            ->where('table', 'A01')
            ->where('categories.0.name', 'Food')
            ->has('categories.0.items'));

    $this->get(route('qr.table.show', Str::random(32)))->assertNotFound();
});

it('takes a guest table order as Draft lines on the open shift, with no staff actor behind it', function () {
    $s = posQrTableSetup();
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;

    $this->post(route('qr.table.orders', $link->token), ['lines' => [['variant_id' => $s['steak']->id, 'quantity' => 2, 'note' => 'Medium rare']]])
        ->assertRedirect();

    $order = PosOrder::query()->sole();
    $line = $order->lines()->sole();

    expect($order->source)->toBe(PosOrderSource::TableQr)
        ->and($order->pos_table_id)->toBe($s['table']->id)
        ->and($order->opened_by_user_id)->toBeNull()
        ->and($order->pos_shift_id)->toBe($s['shift']->id)
        ->and($line->kitchen_status)->toBe(PosKitchenStatus::Draft)
        ->and((string) $line->quantity)->toBe('2.000')
        ->and($line->note)->toBe('Medium rare');
});

it('holds a pay-first QR check for the cashier and releases it only after settlement', function () {
    $s = posQrTableSetup();
    $s['outlet']->forceFill(['operation_mode' => PosOperationMode::PayFirst, 'qr_auto_accept' => true, 'qr_online_payment_enabled' => false])->save();
    $station = PosKitchenStation::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id]);
    app(SavePosKitchenRouting::class)($s['manager'], $s['property'], $s['outlet'], [$s['category']->id => $station->id], []);
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $cart = ['lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1]]];
    $showUrl = route('qr.table.show', $link->token);
    $this->post(route('qr.table.orders', $link->token), $cart)->assertRedirect($showUrl);
    $order = PosOrder::query()->sole();
    $line = $order->lines()->sole();

    $this->get($showUrl)->assertInertia(fn (Assert $page) => $page
        ->where('payFirst', true)
        ->where('showMenu', false)
        ->where('categories', [])
        ->where('openCheck.awaitingPayment', true)
        ->where('openCheck.canPayOnline', false));

    $this->post(route('qr.table.orders', $link->token), $cart)->assertRedirect($showUrl);
    expect($order->lines()->count())->toBe(1);

    $code = $s['property']->code;
    $register = ['property' => $code, 'outlet' => $s['outlet']->id, 'register' => $s['register']->id];
    $this->actingAs($s['manager'])->get(route('pos.terminal', $register + ['tables' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('openFloorPlan', true)
            ->has('floors', 1)
            ->where('openOrders.0.awaitingPayment', true)
            ->where('openOrders.0.tableCode', 'A01'));
    $this->post(route('pos.orders.fire', [$code, $order->id]))->assertRedirect();
    $this->post(route('pos.orders.prebill', [$code, $order->id]))->assertRedirect();

    expect(app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCash('0.01')])->refusal)->toBe('insufficient_payment')
        ->and($line->refresh()->kitchen_status)->toBe(PosKitchenStatus::Draft)
        ->and($order->refresh()->prebill_print_count)->toBe(0)
        ->and(app(KitchenDisplay::class)->tickets($station))->toBeEmpty();

    $this->post(route('pos.orders.settle', [$code, $order->id]), [
        'tenders' => [['tender_type' => 'cash', 'amount' => $order->grand_total, 'tendered_amount' => '200.00']],
    ])->assertRedirect(route('pos.terminal', $register + ['receipt' => $order->id]));

    expect($order->refresh()->status)->toBe(PosOrderStatus::Settled)
        ->and($line->refresh()->kitchen_status)->toBe(PosKitchenStatus::Fired)
        ->and(app(KitchenDisplay::class)->tickets($station))->toHaveCount(1);
    $this->get($showUrl)->assertInertia(fn (Assert $page) => $page->where('status', 'paid'));
});

it('refuses a table order when the outlet has no open shift, or the link has expired', function () {
    $s = posQrTableSetup();
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $lines = ['lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1]]];

    $s['shift']->forceFill(['status' => PosShiftStatus::Closed])->save();
    $this->post(route('qr.table.orders', $link->token), $lines);

    expect(PosOrder::query()->count())->toBe(0);

    $s['shift']->forceFill(['status' => PosShiftStatus::Open])->save();
    $link->forceFill(['expires_at' => now()->subMinute()])->save();
    $this->post(route('qr.table.orders', $link->token), $lines);

    expect(PosOrder::query()->count())->toBe(0)
        ->and(app(QrSessionState::class)($link->refresh()))->toBe(QrSessionState::EXPIRED);
});

it('gives a room QR a fresh PIN and revokes the old token when the PIN is regenerated', function () {
    $s = posQrRoomSetup();
    $old = $s['session'];

    $newPin = app(IssueRoomQrSession::class)($s['property']->id, $s['unit']->id);

    expect($newPin)->toMatch('/^\d{4}$/')
        ->and($old->refresh()->revoked_at)->not->toBeNull()
        ->and(PosQrSession::query()->where('kind', PosQrSessionKind::Room->value)->whereNull('revoked_at')->count())->toBe(1);
});

it('gives no room QR, and needs no PIN pepper, when the property does not use the point of sale', function () {
    $s = posOrderSetup();
    Feature::for($s['property'])->deactivate(Pos::class);
    config(['pos.pin_pepper' => null]);

    $pin = app(IssueRoomQrSession::class)($s['property']->id, $s['unit']->id);

    expect($pin)->toBeNull()
        ->and(PosQrSession::query()->count())->toBe(0);
});

it('revokes a room QR for good after its third lock', function () {
    $s = posQrRoomSetup();
    $token = $s['session']->token;
    $wrong = $s['pin'] === '0000' ? '1111' : '0000';

    for ($lock = 1; $lock <= 3; $lock++) {
        Cache::flush();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('qr.room.unlock', $token), ['pin' => $wrong, 'last_name' => 'Rahman']);
        }

        if ($lock < 3) {
            expect($s['session']->refresh()->lock_count)->toBe($lock);
            $s['session']->forceFill(['locked_until' => now()->subMinute()])->save();
        }
    }

    expect($s['session']->refresh()->revoked_at)->not->toBeNull();
});

it('revokes a room QR when the guest checks out or the check-in is undone', function () {
    $s = posQrRoomSetup();

    app(RevokeRoomQrSessions::class)($s['property']->id, $s['unit']->id);

    expect($s['session']->refresh()->revoked_at)->not->toBeNull();
});

it('opens the room menu only with the stay PIN and the primary guest\'s last name, and locks after five wrong tries', function () {
    $s = posQrRoomSetup();
    $token = $s['session']->token;

    $this->post(route('qr.room.unlock', $token), ['pin' => $s['pin'], 'last_name' => 'Tan'])->assertRedirect(route('qr.room.show', $token));
    $this->get(route('qr.room.show', $token))->assertInertia(fn (Assert $page) => $page->where('unlocked', false));
    $this->post(route('qr.room.unlock', $token), ['pin' => $s['pin'], 'last_name' => 'Rahman'])->assertRedirect(route('qr.room.show', $token));

    $this->get(route('qr.room.show', $token))->assertInertia(fn (Assert $page) => $page->component('qr/room')->where('unlocked', true)->has('outlets'));

    $wrong = $s['pin'] === '0000' ? '1111' : '0000';
    for ($i = 0; $i < 5; $i++) {
        $this->post(route('qr.room.unlock', $token), ['pin' => $wrong, 'last_name' => 'Rahman']);
    }

    expect($s['session']->refresh()->locked_until)->not->toBeNull()
        ->and(app(QrSessionState::class)($s['session']))->toBe(QrSessionState::LOCKED);
});

it('puts a room order on the room-service outlet against the unit, once the guest is verified', function () {
    $s = posQrRoomSetup();
    $token = $s['session']->token;
    $this->post(route('qr.room.unlock', $token), ['pin' => $s['pin'], 'last_name' => 'Rahman']);

    $this->post(route('qr.room.orders', $token), [
        'outlet_id' => $s['outlet']->id,
        'lines' => [['variant_id' => $s['pasta']->id, 'quantity' => 1]],
    ])->assertRedirect();

    $order = PosOrder::query()->sole();

    expect($order->source)->toBe(PosOrderSource::RoomQr)
        ->and($order->reservation_unit_id)->toBe($s['unit']->id)
        ->and($order->diningOption->kind->value)->toBe('room_service')
        ->and($order->lines()->sole()->kitchen_status)->toBe(PosKitchenStatus::Draft);
});

it('refuses a room order for a unit that cannot post, and asks a guest who is not verified to unlock first', function () {
    $s = posQrRoomSetup();
    $token = $s['session']->token;

    $this->post(route('qr.room.orders', $token), ['outlet_id' => $s['outlet']->id, 'lines' => [['variant_id' => $s['pasta']->id, 'quantity' => 1]]])
        ->assertRedirect(route('qr.room.show', $token));

    expect(PosOrder::query()->count())->toBe(0);

    $this->post(route('qr.room.unlock', $token), ['pin' => $s['pin'], 'last_name' => 'Rahman']);
    $s['unit']->forceFill(['no_post' => true])->save();

    $this->post(route('qr.room.orders', $token), ['outlet_id' => $s['outlet']->id, 'lines' => [['variant_id' => $s['pasta']->id, 'quantity' => 1]]]);

    expect(PosOrder::query()->count())->toBe(0);
});

it('lets only a staff member who can sell issue a table link from the register', function () {
    $s = posQrTableSetup();
    $cashier = User::factory()->for($s['property'])->withPermissions(['pos.manage'])->create();

    $this->actingAs($cashier)->post(route('pos.tables.qr', [$s['property']->code, $s['table']->id]))->assertForbidden();
    expect(PosQrSession::query()->count())->toBe(0);

    $this->actingAs($s['manager'])->post(route('pos.tables.qr', [$s['property']->code, $s['table']->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('pos/table-qr')
            ->where('table', 'A01')
            ->where('qrSvg', fn (string $svg): bool => str_contains($svg, '<svg')));
});

it('exposes the room dining QR card on a checked-in reservation and flashes the one-time PIN when regenerated', function () {
    $s = posQrRoomSetup();
    $frontDesk = User::factory()->for($s['property'])->withPermissions(['reservations.view', 'front-desk.check-in'])->create();

    $this->actingAs($frontDesk)
        ->get(route('reservations.show', ['property' => $s['property']->code, 'reservation' => $s['unit']->reservation_id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('roomQr.unitId', $s['unit']->id)
            ->where('roomQr.hasActiveSession', true)
            ->where('roomQr.qrSvg', fn (string $svg): bool => str_contains($svg, '<svg')));

    $this->actingAs($frontDesk)
        ->post(route('pos.room-qr.regenerate', ['property' => $s['property']->code, 'unit' => $s['unit']->id]))
        ->assertRedirect();
});

it('shows the hotel logo to a guest through the QR token only', function () {
    Storage::fake('local');
    $s = posQrTableSetup();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $page = route('qr.table.show', $session->token);

    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('logoUrl', null));

    app(UploadPropertyLogo::class)($s['manager'], $s['property'], UploadedFile::fake()->image('logo.png', 200, 80));
    $logo = $s['property']->refresh()->getFirstMedia(Property::LOGO);

    $this->get($page)->assertInertia(fn (Assert $page) => $page->where('logoUrl', route('qr.logo', ['token' => $session->token, 'v' => $logo->id], false)));
    $this->get(route('qr.logo', $session->token))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get(route('qr.logo', str_repeat('x', 32)))->assertNotFound();
});

it('shows modifier groups and combos on the QR menu, hides POS-only items, and accepts guest choices', function () {
    $s = posQrTableSetup();
    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;

    $group = app(SavePosModifierGroup::class)($s['manager'], $s['property'], new PosModifierGroupInputData(
        name: 'Doneness',
        options: [
            new PosModifierOptionInputData(name: 'Medium', priceDelta: '0.00'),
            new PosModifierOptionInputData(name: 'Well Done', priceDelta: '2.00'),
            new PosModifierOptionInputData(name: 'Staff Secret', priceDelta: '0.00', availability: PosAvailability::PosOnly),
        ],
        itemIds: [$s['steak']->pos_item_id],
        minSelect: 1,
        maxSelect: 1,
    ))->model;

    $steakItem = $s['steak']->item;

    $comboItem = app(SavePosItem::class)($s['manager'], $s['property'], new PosItemInputData(
        name: 'Lunch Set',
        posCategoryId: $s['category']->id,
        variants: [new PosItemVariantInputData('45.00')],
    ))->model;
    app(SavePosComboSlots::class)($s['manager'], $s['property'], $comboItem, [[
        'name' => 'Drink',
        'min' => 1,
        'max' => 1,
        'options' => [['variantId' => $s['mocha']->id, 'upcharge' => '3.00']],
    ]]);
    $slot = $comboItem->comboSlots()->sole();

    app(UpdateOutletItemAvailability::class)($s['manager'], $s['property'], $s['outlet'], $s['pasta'], PosAvailability::PosOnly);

    $this->get(route('qr.table.show', $link->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('categories.0.items', function ($items) use ($steakItem, $comboItem, $s): bool {
                $collection = collect($items);
                $steak = $collection->firstWhere('id', $steakItem->id);
                $combo = $collection->firstWhere('id', $comboItem->id);
                $pasta = $collection->firstWhere('id', $s['pasta']->pos_item_id);

                return $steak !== null
                    && count($steak['modifierGroups']) === 1
                    && count($steak['modifierGroups'][0]['options']) === 2
                    && $combo !== null
                    && $combo['isCombo'] === true
                    && count($combo['comboSlots']) === 1
                    && $pasta === null;
            }));

    $wellDone = $group->options()->where('name', 'Well Done')->sole();
    $secret = $group->options()->where('name', 'Staff Secret')->sole();

    // POS-only modifier or POS-only variant is refused cleanly.
    $this->post(route('qr.table.orders', $link->token), [
        'lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1, 'modifier_option_ids' => [$secret->id]]],
    ])->assertRedirect();
    expect(PosOrder::query()->count())->toBe(0);

    $this->post(route('qr.table.orders', $link->token), [
        'lines' => [['variant_id' => $s['pasta']->id, 'quantity' => 1]],
    ])->assertRedirect();
    expect(PosOrder::query()->count())->toBe(0);

    // Valid modifier + combo order succeeds.
    $this->post(route('qr.table.orders', $link->token), [
        'lines' => [
            ['variant_id' => $s['steak']->id, 'quantity' => 1, 'modifier_option_ids' => [$wellDone->id]],
            ['variant_id' => $comboItem->variants()->sole()->id, 'quantity' => 1, 'combo_selections' => [$slot->id => [$s['mocha']->id]]],
        ],
    ])->assertRedirect();

    $order = PosOrder::query()->sole();
    $steakLine = $order->lines()->where('pos_item_variant_id', $s['steak']->id)->sole();
    $comboPart = $order->lines()->where('line_kind', PosOrderLineKind::ComboComponent->value)->sole();

    expect($steakLine->modifiers()->sole()->option_name)->toBe('Well Done')
        ->and($comboPart->pos_item_variant_id)->toBe($s['mocha']->id)
        ->and((string) $comboPart->unit_price)->toBe('3.00');
});

it('auto-fires pay-later QR lines without firing staff draft lines', function () {
    $s = posQrTableSetup();
    $hot = PosKitchenStation::factory()->create(['property_id' => $s['property']->id, 'pos_outlet_id' => $s['outlet']->id, 'name' => 'Hot']);
    app(SavePosKitchenRouting::class)($s['manager'], $s['property'], $s['outlet'], [$s['category']->id => $hot->id], []);
    $s['outlet']->forceFill(['operation_mode' => PosOperationMode::PayLater, 'qr_auto_accept' => true])->save();

    $link = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $existing = posQrTableOrder($s, $s['table']);
    $staffDraft = posAddLine($s, $existing, $s['pasta']);

    $this->post(route('qr.table.orders', $link->token), [
        'lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1]],
    ])->assertRedirect();

    $qrLine = $existing->lines()->where('pos_item_variant_id', $s['steak']->id)->sole();

    expect($qrLine->kitchen_status)->toBe(PosKitchenStatus::Fired)
        ->and($qrLine->kitchen_station_id)->toBe($hot->id)
        ->and($staffDraft->refresh()->kitchen_status)->toBe(PosKitchenStatus::Draft)
        ->and(app(KitchenDisplay::class)->tickets($hot))->toHaveCount(1);
});

it('flashes the one-time room QR PIN automatically when front desk checks a unit in', function () {
    $s = posOrderSetup();
    $property = $s['property'];
    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '101']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
        'room_type_id' => $roomType->id,
        'arrival_date' => today()->toDateString(),
        'departure_date' => today()->addDays(2)->toDateString(),
    ]);
    $unit->nights()->update(['room_id' => $room->id]);

    $frontDesk = User::factory()->for($property)->withPermissions(['reservations.view', 'front-desk.check-in', 'front-desk.check-in-without-card'])->create();

    $response = $this->actingAs($frontDesk)->post(
        route('reservations.units.check-in', ['property' => $property->code, 'reservation' => $reservation->id, 'unit' => $unit->id]),
        ['without_card' => true],
    );

    $response->assertRedirect()->assertSessionHasNoErrors();
    $flash = session(SessionKey::FLASH_DATA);

    expect($unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($flash['roomQrPin']['unitId'] ?? null)->toBe($unit->id)
        ->and($flash['roomQrPin']['pin'] ?? null)->toMatch('/^\d{4}$/');
});
