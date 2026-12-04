<?php

use App\Enums\OwnerPaymentStatus;
use App\Enums\PermissionEnum;
use App\Models\BusinessDate;
use App\Models\OwnerPayment;
use App\Models\PropertyBankAccount;
use App\Models\UnitOwnerBankAccount;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

function bankPayload(array $overrides = []): array
{
    return ['bank_name' => 'Maybank', 'account_name' => 'Maple Suites', 'account_number' => '5123 4567 8901', 'swift_code' => 'maybmykl', ...$overrides];
}

beforeEach(function () {
    $this->withoutVite();
    $this->property = statementProperty();
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-03']);
    $this->owner = makeUnitOwner($this->property, ['name' => 'Maple Suites']);
    makeOwnedRoom($this->property, $this->owner, 'A-1', '2026-09-02');
    $this->staff = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage, PermissionEnum::SettingsManage])->create();
    $route = ['property' => $this->property, 'unitOwner' => $this->owner];
    $this->bankUrl = route('settings.unit-owners.bank.update', $route);
    $this->paymentUrl = route('finance.owner-statements.payment.update', [...$route, 'month' => '2026-09']);
});

test('the operator saves bank details, the number is encrypted and the change is logged as operator', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload())->assertRedirect();

    $account = UnitOwnerBankAccount::query()->sole();
    expect($account->account_number)->toBe('5123 4567 8901')
        ->and($account->swift_code)->toBe('MAYBMYKL')
        ->and(DB::table('unit_owner_bank_accounts')->value('account_number'))->not->toContain('5123');

    $log = Activity::query()->where('event', 'unit-owner.bank-account-changed')->sole();
    expect($log->getProperty('by'))->toBe('operator')
        ->and($log->causer_id)->toBe($this->staff->id)
        ->and(json_encode($log->getProperty('changes')))->not->toContain('5123');
});

test('saving unchanged bank details logs nothing, a real change logs only the difference', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());
    $this->put($this->bankUrl, bankPayload());
    expect(Activity::query()->where('event', 'unit-owner.bank-account-changed')->count())->toBe(1);

    $this->put($this->bankUrl, bankPayload(['bank_name' => 'CIMB']));
    $latest = Activity::query()->where('event', 'unit-owner.bank-account-changed')->latest('id')->first();
    expect($latest->getProperty('changes'))->toHaveCount(1)
        ->and($latest->getProperty('changes')[0])->toMatchArray(['from' => 'Maybank', 'to' => 'CIMB']);
});

test('bank details are validated and need the manage permission', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload(['account_number' => 'bad;number', 'swift_code' => 'x']))
        ->assertSessionHasErrors(['account_number', 'swift_code']);

    $viewer = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $this->actingAs($viewer)->put($this->bankUrl, bankPayload())->assertForbidden();
});

test('the owner edits their own bank details in the portal and it is logged as owner', function () {
    $user = unitOwnerLogin($this->owner);
    $other = makeUnitOwner($this->property);

    $this->actingAs($user)->put(route('owner.bank.update', $this->property), bankPayload())->assertRedirect();

    expect(UnitOwnerBankAccount::query()->sole()->unit_owner_id)->toBe($this->owner->id)
        ->and(UnitOwnerBankAccount::query()->where('unit_owner_id', $other->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'unit-owner.bank-account-changed')->sole()->getProperty('by'))->toBe('owner');

    $this->get(route('owner.bank', $this->property))->assertInertia(fn (Assert $page) => $page
        ->component('owner/bank')->where('bank.bankName', 'Maybank')->where('history.0.by', 'owner'));
});

test('a staff edit shows in the owner history as operator', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());

    $this->actingAs(unitOwnerLogin($this->owner))->get(route('owner.bank', $this->property))
        ->assertInertia(fn (Assert $page) => $page->where('history.0.by', 'operator'));
});

test('a pending login cannot open the owner bank page', function () {
    $this->actingAs(unitOwnerLogin($this->owner, active: false))->get(route('owner.bank', $this->property))->assertNotFound();
});

test('a payment needs an issued statement', function () {
    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'paid', 'amount' => '100.00', 'paid_on' => '2026-10-02'])
        ->assertInertiaFlash('toast.type', 'error');

    expect(OwnerPayment::query()->count())->toBe(0);
});

test('the operator records paid with a reference, the bank is snapshotted and the owner sees it', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());

    $this->put($this->paymentUrl, ['status' => 'paid', 'amount' => '2639.00', 'paid_on' => '2026-10-02', 'method' => 'bank_transfer', 'reference' => 'TRX-889'])
        ->assertInertiaFlash('toast.type', 'success');

    $payment = OwnerPayment::query()->sole();
    expect($payment->status)->toBe(OwnerPaymentStatus::Paid)
        ->and($payment->reference)->toBe('TRX-889')
        ->and($payment->bank_snapshot['account_number'])->toBe('••••8901');

    $this->actingAs(unitOwnerLogin($this->owner))->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('payment.status', 'paid')->where('payment.reference', 'TRX-889'));
});

test('a second save updates the same payment and a reissued statement keeps it', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'processing']);
    $this->put($this->paymentUrl, ['status' => 'partial', 'amount' => '1000.00', 'paid_on' => '2026-10-02']);

    expect(OwnerPayment::query()->count())->toBe(1)
        ->and(OwnerPayment::query()->sole()->status)->toBe(OwnerPaymentStatus::Partial);
});

test('payment rules: paid needs amount and date, on hold needs a reason, the date cannot be in the future', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff);

    $this->put($this->paymentUrl, ['status' => 'paid'])->assertSessionHasErrors(['amount', 'paid_on']);
    $this->put($this->paymentUrl, ['status' => 'on_hold'])->assertSessionHasErrors(['note']);
    $this->put($this->paymentUrl, ['status' => 'paid', 'amount' => '10', 'paid_on' => now()->addDay()->toDateString()])->assertSessionHasErrors(['paid_on']);
    $this->put($this->paymentUrl, ['status' => 'paid', 'amount' => '-5', 'paid_on' => '2026-10-02'])->assertSessionHasErrors(['amount']);
    $this->put($this->paymentUrl, ['status' => 'on_hold', 'note' => 'Bank details unverified'])->assertSessionDoesntHaveErrors();
});

test('an owner statement page shows no payment before one is recorded', function () {
    issueStatementFor($this->owner, '2026-09-01');

    $this->actingAs(unitOwnerLogin($this->owner))->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('payment', null));
});

test('staff statement page carries the bank and payment', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());

    $this->get(route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $this->owner, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('bank.accountNumber', '5123 4567 8901')->where('payment', null)->has('paymentStatuses', 7));
});

test('the unit owners settings page lists each owner with their bank and recent changes', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());

    $this->get(route('settings.unit-owners.index', $this->property))->assertInertia(fn (Assert $page) => $page
        ->where('owners.0.bank.bankName', 'Maybank')->where('owners.0.bankHistory.0.by', 'operator'));
});

test('the statements list shows each issued owner payment status, and a dash before issue', function () {
    $paid = makeUnitOwner($this->property, ['name' => 'Zed Villas']);
    makeOwnedRoom($this->property, $paid, 'B-1', '2026-09-02');
    makeOwnedRoom($this->property, makeUnitOwner($this->property, ['name' => 'Yan Villas']), 'C-1', '2026-09-02');
    issueStatementFor($this->owner, '2026-09-01');
    issueStatementFor($paid, '2026-09-01');
    $this->actingAs($this->staff)->put(route('finance.owner-statements.payment.update', ['property' => $this->property, 'unitOwner' => $paid, 'month' => '2026-09']), ['status' => 'processing']);

    $this->get(route('finance.owner-statements.index', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.ownerName', 'Maple Suites')->where('rows.0.payment.value', 'pending')
            ->where('rows.1.ownerName', 'Yan Villas')->where('rows.1.payment', null)
            ->where('rows.2.ownerName', 'Zed Villas')->where('rows.2.payment.value', 'processing'));
});

test('validation messages say what to do', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff);

    $this->put($this->bankUrl, bankPayload(['account_number' => 'bad;number', 'swift_code' => 'x']))
        ->assertSessionHasErrors(['account_number' => 'Use letters, numbers, spaces and dashes only.', 'swift_code' => 'A SWIFT code is 8 or 11 letters and numbers.']);
    $this->put($this->paymentUrl, ['status' => 'paid'])
        ->assertSessionHasErrors(['amount' => 'Enter the amount.', 'paid_on' => 'Pick the date.']);
});

test('the owner statement list carries each month payment, and none while nothing is recorded', function () {
    issueStatementFor($this->owner, '2026-09-01');
    issueStatementFor($this->owner, '2026-08-01');
    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'paid', 'amount' => '100.00', 'paid_on' => '2026-10-02', 'reference' => 'REF-9']);

    $this->actingAs(unitOwnerLogin($this->owner))->get(route('owner.statements', $this->property))
        ->assertInertia(fn (Assert $page) => $page
            ->where('statements.0.month', '2026-09')->where('statements.0.payment.status', 'paid')->where('statements.0.payment.reference', 'REF-9')
            ->where('statements.1.month', '2026-08')->where('statements.1.payment', null));
});

test('an owner who owes the operator sees where to pay, until it is paid; a normal statement shows none', function () {
    PropertyBankAccount::factory()->for($this->property)->create(['bank_name' => 'Operator Bank']);
    PropertyBankAccount::factory()->for($this->property)->create(['bank_name' => 'Hidden Bank', 'active' => false]);
    issueStatementFor($this->owner, '2026-09-01', ['owner_amount' => '-25.00']);
    issueStatementFor($this->owner, '2026-08-01', ['owner_amount' => '300.00']);
    $owner = unitOwnerLogin($this->owner);
    $owes = route('owner.statement', ['property' => $this->property, 'month' => '2026-09']);

    $this->actingAs($owner)->get($owes)->assertInertia(fn (Assert $page) => $page
        ->has('payTo', 1)->where('payTo.0.bankName', 'Operator Bank'));
    $this->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-08']))
        ->assertInertia(fn (Assert $page) => $page->has('payTo', 0));

    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'paid', 'amount' => '25.00', 'paid_on' => '2026-10-02']);
    $this->actingAs($owner)->get($owes)->assertInertia(fn (Assert $page) => $page->has('payTo', 0));
});

test('an owner who owes can report a payment, which waits for the operator to confirm', function () {
    issueStatementFor($this->owner, '2026-09-01', ['owner_amount' => '-25.00']);
    $owner = unitOwnerLogin($this->owner);
    $url = route('owner.statement.payment', ['property' => $this->property, 'month' => '2026-09']);

    $this->actingAs($owner)->post($url, ['amount' => '25.00', 'paid_on' => '2026-10-02', 'reference' => 'MY-REF'])
        ->assertInertiaFlash('toast.type', 'success');

    $payment = OwnerPayment::query()->sole();
    expect($payment->status)->toBe(OwnerPaymentStatus::Reported)
        ->and($payment->recorded_by)->toBe($owner->id)
        ->and(Activity::query()->where('event', 'owner-payment.reported')->count())->toBe(1);

    // sent again, it corrects the same row
    $this->post($url, ['amount' => '24.00', 'paid_on' => '2026-10-03', 'reference' => 'MY-REF-2']);
    expect(OwnerPayment::query()->count())->toBe(1)->and(OwnerPayment::query()->sole()->amount)->toBe('24.00');

    $this->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('canReport', true)->where('payment.status', 'reported'));

    // the operator confirms: Paid, and the owner can no longer report
    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'paid', 'amount' => '24.00', 'paid_on' => '2026-10-03']);
    $this->actingAs($owner)->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('canReport', false));
    $this->post($url, ['amount' => '1.00', 'paid_on' => '2026-10-04'])->assertInertiaFlash('toast.type', 'error');
    expect(OwnerPayment::query()->sole()->status)->toBe(OwnerPaymentStatus::Paid);
});

test('an owner cannot report on a statement where the operator pays them, or a future date', function () {
    issueStatementFor($this->owner, '2026-09-01', ['owner_amount' => '300.00']);
    $owner = unitOwnerLogin($this->owner);
    $url = route('owner.statement.payment', ['property' => $this->property, 'month' => '2026-09']);

    $this->actingAs($owner)->post($url, ['amount' => '300.00', 'paid_on' => '2026-10-02'])->assertInertiaFlash('toast.type', 'error');
    expect(OwnerPayment::query()->count())->toBe(0);
    $this->get(route('owner.statement', ['property' => $this->property, 'month' => '2026-09']))
        ->assertInertia(fn (Assert $page) => $page->where('canReport', false));

    $this->post($url, ['amount' => 'abc', 'paid_on' => now()->addDay()->toDateString()])->assertSessionHasErrors(['amount', 'paid_on']);
});

test('an owner can only report for their own statement, and the operator cannot pick the owner-reported status', function () {
    issueStatementFor($this->owner, '2026-09-01', ['owner_amount' => '-25.00']);
    $stranger = unitOwnerLogin(makeUnitOwner($this->property));

    $this->actingAs($stranger)->post(route('owner.statement.payment', ['property' => $this->property, 'month' => '2026-09']), ['amount' => '25.00', 'paid_on' => '2026-10-02'])
        ->assertInertiaFlash('toast.type', 'error');
    expect(OwnerPayment::query()->count())->toBe(0);

    $this->actingAs($this->staff)->put($this->paymentUrl, ['status' => 'reported'])->assertSessionHasErrors(['status']);
});

test('staff who only view statements get the account number masked, staff who manage get it in full', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());
    $show = route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $this->owner, 'month' => '2026-09']);

    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('bank.accountNumber', '5123 4567 8901'));

    $viewer = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $this->actingAs($viewer)->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('bank.accountNumber', '••••8901')->where('bank.bankName', 'Maybank'));
});

test('support viewing as staff can read but never edit an owner bank account', function () {
    $this->actingAs($this->staff)->put($this->bankUrl, bankPayload());
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post(route('view-as.store', $this->property->code), ['user' => $this->staff->id, 'reason' => 'support'])->assertRedirect();

    $this->put($this->bankUrl, bankPayload(['bank_name' => 'Hijacked Bank']))
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Not available during support access']);

    expect(UnitOwnerBankAccount::query()->sole()->bank_name)->toBe('Maybank');
});

test('support can record an owner payment in a session only while the property allows money corrections', function () {
    issueStatementFor($this->owner, '2026-09-01');
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post(route('view-as.store', $this->property->code), ['user' => $this->staff->id, 'reason' => 'support'])->assertRedirect();

    $this->put($this->paymentUrl, ['status' => 'processing'])->assertInertiaFlash('toast.type', 'success');
    expect(OwnerPayment::query()->sole()->status)->toBe(OwnerPaymentStatus::Processing);

    $this->property->settings()->update(['allow_support_money_corrections' => false]);
    $this->put($this->paymentUrl, ['status' => 'paid', 'amount' => '10.00', 'paid_on' => '2026-10-02'])
        ->assertRedirect()->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'The owner has not allowed refunds and voids during support access']);
    expect(OwnerPayment::query()->sole()->status)->toBe(OwnerPaymentStatus::Processing);
});
