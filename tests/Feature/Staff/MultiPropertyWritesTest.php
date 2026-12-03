<?php

require_once __DIR__.'/../Support/EventSetup.php';
require_once __DIR__.'/../Support/GroupSetup.php';
require_once __DIR__.'/../Support/GuestRequestSetup.php';
require_once __DIR__.'/../Support/PastStaySetup.php';
require_once __DIR__.'/../Support/PosSetup.php';
require_once __DIR__.'/../Support/PosTerminalSetup.php';

use App\Actions\Events\PostEventCharge;
use App\Actions\Folio\BillToGuest;
use App\Actions\Folio\PostPrecalculatedCharge;
use App\Actions\FrontDesk\CheckInUnit;
use App\Actions\GuestRequests\AssignGuestRequest;
use App\Actions\Payments\RecordPayment;
use App\Actions\Pos\ClockInPosStaff;
use App\Actions\Pos\RedeemMeal;
use App\Actions\Pos\SetPosStaffPin;
use App\Actions\Pos\VerifyPosApproval;
use App\Actions\Pos\VerifyPosPin;
use App\Actions\Reservations\AttachGuest;
use App\Actions\Staff\ResetTemporaryPassword;
use App\Data\Folio\NewChargeData;
use App\Data\Payments\NewPaymentData;
use App\Enums\DefaultRoleEnum;
use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Enums\PaymentPurpose;
use App\Enums\PermissionEnum;
use App\Enums\PosPinOutcome;
use App\Enums\PropertyStatus;
use App\Enums\UnitStatus;
use App\Models\ChargeItem;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\GuestRequest;
use App\Models\PosTerminalDevice;
use App\Models\Property;
use App\Models\ReservationUnit;
use App\Models\UnitAddOn;
use App\Models\User;
use App\Notifications\GoLiveApproved;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Pos\PosStaffRecipients;
use App\Services\Staff\PendingSignInUsers;
use Brick\Money\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Staff whose home is another property, with a membership at this one. */
function visitingStaff(Property $property): User
{
    $user = User::factory()->create();
    $user->memberships()->create(['property_id' => $property->id]);

    return $user;
}

function leaveProperty(User $user, Property $property): void
{
    $user->memberships()->where('property_id', $property->id)->update(['deactivated_at' => now()]);
}

test('staff check in a unit with an add-on at their second property only while they have access', function () {
    $setup = pastStaySetup();
    $property = $setup['user']->property;
    $visitor = visitingStaff($property);
    $unit = pastStayUnit($setup, '2026-10-12', '2026-10-16');
    $item = ChargeItem::factory()->create(['property_id' => $property->id, 'default_amount' => '20.00']);
    $addOn = UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'charge_item_id' => $item->id, 'quantity' => 2, 'unit_amount' => '20.00', 'service_date' => null]);

    leaveProperty($visitor, $property);

    expect(app(CheckInUnit::class)($visitor, $unit)->refusal)->toBe('unit_not_postable')
        ->and($unit->refresh()->status)->toBe(UnitStatus::Confirmed);

    $visitor->memberships()->where('property_id', $property->id)->update(['deactivated_at' => null]);

    expect(app(CheckInUnit::class)($visitor, $unit)->refusal)->toBeNull()
        ->and($unit->refresh()->status)->toBe(UnitStatus::CheckedIn)
        ->and($addOn->refresh()->folio_line_id)->not->toBeNull();
});

test('staff post a precalculated charge and redeem a meal at their second property only while they have access', function () {
    $setup = mealSetup();
    $property = $setup['property'];
    $visitor = visitingStaff($property);
    /** @var ReservationUnit $unit */
    $unit = $setup['unit'];
    $folio = Folio::query()->where('reservation_unit_id', $unit->id)->first()
        ?? Folio::factory()->forUnit($unit)->create(['property_id' => $property->id, 'reservation_id' => $unit->reservation_id]);
    $code = ChargeItem::factory()->create(['property_id' => $property->id])->transactionCode;
    $post = fn (string $key) => app(PostPrecalculatedCharge::class)($visitor, $unit, $folio, $code, 'Dinner', Money::of('10.00', 'MYR'), [], $key, $unit);
    $redeem = fn () => app(RedeemMeal::class)($visitor, $unit, $setup['period'], $setup['date'], 1);

    expect($post('pos:one')->refusal)->toBeNull()
        ->and($redeem()->refusal)->toBeNull();

    leaveProperty($visitor, $property);

    expect($post('pos:two')->refusal)->toBe('unit_not_postable')
        ->and($redeem()->refusal)->toBe('unit_not_eligible')
        ->and(FolioLine::query()->where('idempotency_key', 'pos:two')->exists())->toBeFalse();
});

test('staff post an event charge and payment at their second property only while they have access', function () {
    ['property' => $property, 'owner' => $owner, 'cash' => $cash, 'hall' => $hall] = eventSetup();
    [, $folio] = makeEvent($property, $owner);
    $visitor = visitingStaff($property);
    $charge = fn () => app(PostEventCharge::class)($visitor, $folio, new NewChargeData(chargeItemId: $hall->id, transactionCodeId: null, description: null, quantity: 1, unitAmount: '1000.00', idempotencyKey: 'manual:'.Str::uuid()));
    $pay = fn () => app(RecordPayment::class)->forEvent($visitor, $folio, NewPaymentData::from(['paymentMethodId' => $cash->id, 'purpose' => PaymentPurpose::Advance, 'amount' => '500.00', 'reference' => null, 'idempotencyKey' => (string) Str::uuid()]));

    expect($charge()->refusal)->toBeNull()
        ->and($pay()->refusal)->toBeNull();

    leaveProperty($visitor, $property);

    expect($charge()->refusal)->toBe('charge_not_found')
        ->and($pay()->refusal)->toBe('payment_not_found');
});

test('staff bill a guest at their second property only while they have access', function () {
    $setup = posSetup();
    $property = $setup['property'];
    $visitor = visitingStaff($property);
    $guest = Guest::factory()->create(['property_id' => $property->id]);
    app(AttachGuest::class)($setup['actor'], $setup['unit'], $guest);
    $bill = fn () => app(BillToGuest::class)($visitor, $setup['unit'], $guest);

    leaveProperty($visitor, $property);
    expect($bill()->refusal)->toBe('guest_not_on_unit');

    $visitor->memberships()->where('property_id', $property->id)->update(['deactivated_at' => null]);
    expect($bill()->refusal)->toBeNull();
});

test('a till PIN stops when staff lose access there, even when they still work at another property', function () {
    Cache::flush();
    $setup = nativePosSetup();
    $cashier = $setup['cashier'];
    $cashier->memberships()->create(['property_id' => Property::factory()->create()->id]);
    $verify = fn () => app(VerifyPosPin::class)($setup['property'], $setup['device'], $cashier, '1234');
    $openTill = fn () => $this->actingAs($setup['manager'])
        ->withSession(['pos_terminal_locked' => true, 'pos_terminal_property_id' => $setup['property']->id, 'pos_active_actor_id' => $cashier->id])
        ->withCookie(PosTerminalDevice::COOKIE, $setup['token'])
        ->get(route('pos.index', $setup['property']->code));

    expect($verify()->isVerified())->toBeTrue();
    $openTill();
    expect(session('pos_active_actor_id'))->toBe($cashier->id);

    leaveProperty($cashier, $setup['property']);

    expect($verify()->outcome)->toBe(PosPinOutcome::InvalidPin);
    $openTill();
    expect(session('pos_active_actor_id'))->toBeNull();
});

test('nobody resets or shares the temp password of staff who may open another property', function () {
    $setup = groupSetup();
    $frontDesk = $setup['frontDesk'];
    $frontDesk->forceFill(['temporary_password' => 'Kopi-7342-Meja', 'temporary_password_expires_at' => now()->addDays(5), 'must_change_password' => true])->save();
    $code = $setup['sepilok']->code;

    expect(app(PendingSignInUsers::class)->count($setup['sepilok']))->toBe(1);

    grantKinabatangan($setup, $frontDesk, DefaultRoleEnum::Owner);
    $password = $frontDesk->refresh()->password;

    $this->actingAs($setup['manager'])
        ->post(route('settings.staff.temp-passwords.reset', $code), ['user_ids' => [$frontDesk->id]])
        ->assertInertiaFlash('toast.type', 'error');
    $this->post(route('settings.staff.temp-passwords.message', $code), ['user_ids' => [$frontDesk->id]])
        ->assertOk()->assertJsonPath('count', 0);
    $this->get(route('settings.staff.index', $code))
        ->assertInertia(fn ($page) => $page->where('staff', fn ($staff) => collect($staff)->firstWhere('name', 'Farid')['canResetPassword'] === false
            && collect($staff)->firstWhere('name', 'Farid')['temporaryPasswordExpiresAt'] === null));

    expect($frontDesk->refresh()->password)->toBe($password)
        ->and(app(PendingSignInUsers::class)->count($setup['sepilok']))->toBe(0);

    leaveProperty($frontDesk, $setup['kinabatangan']);

    expect(app(ResetTemporaryPassword::class)($setup['manager'], $frontDesk))->toBeTrue();
});

test('staff use one till PIN at every property with Native POS they may open', function () {
    Cache::flush();
    $home = nativePosSetup();
    $second = nativePosSetup();
    $cashier = $home['cashier'];
    $cashier->memberships()->create(['property_id' => $second['property']->id]);

    $second['outlet']->forceFill(['pos_enabled' => true])->save();

    expect(app(SetPosStaffPin::class)($cashier, '5678'))->toBeNull()
        ->and(app(VerifyPosPin::class)($home['property'], $home['device'], $cashier, '5678')->isVerified())->toBeTrue()
        ->and(app(VerifyPosPin::class)($second['property'], $second['device'], $cashier, '5678')->isVerified())->toBeTrue()
        ->and(app(ClockInPosStaff::class)($cashier, $second['property'], $second['outlet'])->refusal)->toBeNull();

    leaveProperty($cashier, $second['property']);

    expect(app(VerifyPosPin::class)($second['property'], $second['device'], $cashier, '5678')->isVerified())->toBeFalse();
});

test('a till PIN is as long as the strictest role, and an approval needs the role at that property', function () {
    Cache::flush();
    $home = nativePosSetup();
    $second = nativePosSetup();
    $manager = $home['manager'];
    $manager->memberships()->create(['property_id' => $second['property']->id]);

    expect(app(SetPosStaffPin::class)($manager, '1234'))->toBe('pin_too_short_for_role')
        ->and(app(SetPosStaffPin::class)($manager, '654321'))->toBeNull();

    $approve = fn (array $at) => app(VerifyPosApproval::class)($at['property'], $at['device'], $at['cashier'], $manager->id, '654321', PermissionEnum::PosRefund, false, 'refund');

    expect($approve($home)->isVerified())->toBeTrue()
        ->and($approve($second)->outcome)->toBe(PosPinOutcome::ApproverLacksPermission);
});

test('a guest request can be assigned only to staff with access to the property', function () {
    $setup = guestRequestSetup();
    $request = GuestRequest::factory()->create(['property_id' => $setup['property']->id, 'reservation_unit_id' => $setup['unit']->id]);
    $visitor = visitingStaff($setup['property']);

    expect(app(AssignGuestRequest::class)($setup['owner'], $request, $visitor)->isRefused())->toBeFalse()
        ->and($request->refresh()->assigned_to)->toBe($visitor->id);

    leaveProperty($visitor, $setup['property']);

    expect(app(AssignGuestRequest::class)($setup['owner'], $request, $visitor)->isRefused())->toBeTrue();
});

test('till alerts reach staff of the group with the permission there, and not staff who lost access', function () {
    $setup = groupSetup();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Owner);
    $names = fn (): array => app(PosStaffRecipients::class)->holding($setup['kinabatangan'], PermissionEnum::SettingsManage)->pluck('name')->all();

    expect($names())->toContain('Mira');

    leaveProperty($setup['manager'], $setup['kinabatangan']);

    expect($names())->not->toContain('Mira');
});

test('a notification follows the settings of the property it is about, not the home property', function () {
    $home = Property::factory()->live()->create();
    $second = Property::factory()->live()->create();
    $user = User::factory()->for($home)->create();
    $user->memberships()->create(['property_id' => $second->id]);
    $home->notificationSettings()->create(['type' => NotificationType::AiCapNearlyReached, 'channel' => NotificationChannel::Mail, 'enabled' => false]);
    $preferences = app(NotificationPreferences::class);

    expect($preferences->channelsFor($user, NotificationType::AiCapNearlyReached))->not->toContain('mail')
        ->and($preferences->channelsFor($user, NotificationType::AiCapNearlyReached, $second))->toContain('mail')
        ->and((new GoLiveApproved($second->name, $second->code))->via($user))->toContain('database')
        ->and($preferences->enablingProperty($user, NotificationType::AiCapNearlyReached, NotificationChannel::Mail)->id)->toBe($second->id);
});

test('an Owner from another property of the group runs setup, and other roles wait', function () {
    $setup = groupSetup();
    $setup['kinabatangan']->forceFill(['status' => PropertyStatus::Live])->save();
    grantKinabatangan($setup, $setup['manager'], DefaultRoleEnum::Owner);
    grantKinabatangan($setup, $setup['frontDesk'], DefaultRoleEnum::FrontDesk);
    $setup['kinabatangan']->forceFill(['status' => PropertyStatus::Onboarding])->save();
    $code = $setup['kinabatangan']->code;

    $this->actingAs($setup['manager'])->get(route('onboarding.basics.edit', $code))->assertOk();
    $this->actingAs($setup['frontDesk'])->get(route('onboarding.basics.edit', $code))->assertRedirect(route('onboarding.waiting', $code));
});
