<?php

use App\Actions\Concierge\RequestConciergeCheckOut;
use App\Actions\Concierge\RequestConciergeRefund;
use App\Actions\Concierge\SubmitConciergeRequest;
use App\Actions\GuestRequests\AssignGuestRequest;
use App\Actions\GuestRequests\OpenGuestRequest;
use App\Enums\GuestRequestSource;
use App\Enums\GuestRequestType;
use App\Enums\PermissionEnum;
use App\Enums\UnitStatus;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

require_once __DIR__.'/../Support/GuestRequestSetup.php';

/**
 * The in-app notifications saved for a user, as `type` => `data`.
 *
 * @return array<string, array<string, mixed>>
 */
function savedNotifications(User $user): array
{
    return DatabaseNotification::query()->whereMorphedTo('notifiable', $user)->get()
        ->mapWithKeys(fn (DatabaseNotification $notification): array => [$notification->data['type'] => $notification->data])
        ->all();
}

it('tells staff who view guest requests about a request the guest sends, in-app only', function () {
    $setup = guestRequestSetup();
    $viewer = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::GuestRequestsView])->create();
    $other = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskView])->create();

    app(SubmitConciergeRequest::class)($setup['unit'], GuestRequestType::Housekeeping, 'Two extra towels');

    $data = savedNotifications($viewer)['guest_request_received'];
    expect($data['title'])->toBe('New guest request: Housekeeping')
        ->and($data['body'])->toBe('Room 101 · Two extra towels')
        ->and($data['property_code'])->toBe($setup['property']->code)
        ->and($data['url'])->toBe(route('guest-requests.index', ['property' => $setup['property']->code]))
        ->and(savedNotifications($setup['owner']))->toHaveKey('guest_request_received')
        ->and(savedNotifications($other))->toBe([]);
});

it('sends nothing for a request staff record or a refused one', function () {
    $setup = guestRequestSetup();

    app(OpenGuestRequest::class)($setup['owner'], $setup['property'], GuestRequestType::Housekeeping, GuestRequestSource::InPerson, 'Towels', $setup['unit'], null);
    $setup['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    app(SubmitConciergeRequest::class)($setup['unit'], GuestRequestType::Housekeeping, 'Towels');

    expect(DatabaseNotification::query()->count())->toBe(0);
});

it('tells staff who check out guests that the guest asks to check out, and opens the reservation', function () {
    $setup = guestRequestSetup();
    $cashier = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::FrontDeskCheckOut])->create();

    app(RequestConciergeCheckOut::class)($setup['unit'], 'We leave at 10 am');

    $data = savedNotifications($cashier)['check_out_requested'];
    expect($data['title'])->toBe('Aisha Rahman asks to check out')
        ->and($data['body'])->toBe('Room 101 · Check-out request: We leave at 10 am')
        ->and($data['url'])->toBe(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['unit']->reservation_id]))
        ->and(savedNotifications($setup['owner']))->not->toHaveKey('guest_request_received');
});

it('tells staff who can refund that a guest who checked out asks for a refund', function () {
    $setup = guestRequestSetup();
    $setup['property']->settings->forceFill(['concierge_refund_requests_enabled' => true])->save();
    $setup['unit']->forceFill(['status' => UnitStatus::CheckedOut, 'checked_out_at' => now()])->save();
    $refunder = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::PaymentRefund])->create();

    app(RequestConciergeRefund::class)($setup['unit'], 'Left a day early');

    expect(savedNotifications($refunder)['refund_requested']['title'])->toBe('Aisha Rahman asks for a refund');
});

it('tells the person a request is given to, but not someone who takes it themselves or a cleared assignment', function () {
    $setup = guestRequestSetup();
    $housekeeper = User::factory()->for($setup['property'])->withPermissions([PermissionEnum::GuestRequestsResolve])->create();
    $request = app(OpenGuestRequest::class)($setup['owner'], $setup['property'], GuestRequestType::Maintenance, GuestRequestSource::InPerson, 'Shower drain blocked', $setup['unit'], null)->request;

    app(AssignGuestRequest::class)($setup['owner'], $request, $housekeeper);
    app(AssignGuestRequest::class)($setup['owner'], $request, $housekeeper);
    app(AssignGuestRequest::class)($setup['owner'], $request, null);
    app(AssignGuestRequest::class)($setup['owner'], $request, $setup['owner']);

    expect(savedNotifications($housekeeper)['guest_request_assigned']['title'])->toBe('Guest request assigned to you: Maintenance')
        ->and(DatabaseNotification::query()->whereMorphedTo('notifiable', $housekeeper)->count())->toBe(1)
        ->and(savedNotifications($setup['owner']))->toBe([]);
});
