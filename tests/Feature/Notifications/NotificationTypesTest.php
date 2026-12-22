<?php

use App\Enums\NotificationChannel;
use App\Enums\NotificationType;
use App\Models\User;
use App\Notifications\PropertyNotification;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Contracts\Queue\ShouldQueue;

class TestPropertyNotification extends PropertyNotification
{
    /**
     * @return array{message: string, type: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'message' => 'Test notification',
            'type' => $this->type->value,
        ];
    }
}

test('notification types define their delivery rules', function (
    NotificationType $type,
    array $channels,
    array $optOut,
    ?string $permission,
) {
    expect(array_map(fn (NotificationChannel $channel): string => $channel->value, $type->channels()))
        ->toBe($channels)
        ->and($type->defaultEnabled(NotificationChannel::Mail))->toBe(in_array('mail', $channels, true))
        ->and($type->defaultEnabled(NotificationChannel::Database))->toBe(in_array('database', $channels, true))
        ->and($type->canOptOut(NotificationChannel::Mail))->toBe($optOut['mail'])
        ->and($type->canOptOut(NotificationChannel::Database))->toBe($optOut['database'])
        ->and($type->recipientPermission())->toBe($permission);
})->with([
    'night audit completed' => [NotificationType::NightAuditCompleted, ['mail', 'database'], ['mail' => true, 'database' => true], 'night-audit.receive-report'],
    'night audit exceptions' => [NotificationType::NightAuditExceptions, ['mail', 'database'], ['mail' => true, 'database' => true], 'night-audit.receive-report'],
    'night audit failed' => [NotificationType::NightAuditFailed, ['mail', 'database'], ['mail' => true, 'database' => false], 'night-audit.run'],
    'registration card link' => [NotificationType::RegistrationCardLink, ['mail'], ['mail' => false, 'database' => false], null],
    'onboarding reminder' => [NotificationType::OnboardingReminder, ['mail', 'database'], ['mail' => true, 'database' => true], null],
    'dorm strategy changed' => [NotificationType::DormStrategyChanged, ['mail', 'database'], ['mail' => true, 'database' => true], null],
    'support access used' => [NotificationType::SupportAccessUsed, ['database'], ['mail' => false, 'database' => false], null],
    'go-live approved' => [NotificationType::GoLiveApproved, ['mail', 'database'], ['mail' => true, 'database' => false], null],
    'go-live sent back' => [NotificationType::GoLiveRejected, ['mail', 'database'], ['mail' => true, 'database' => false], null],
    'portal booking created' => [NotificationType::PortalBookingCreated, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'portal booking cancelled' => [NotificationType::PortalBookingCancelled, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'portal cancellation requested' => [NotificationType::PortalCancellationRequested, ['mail', 'database'], ['mail' => true, 'database' => false], 'reservations.manage'],
    'channel booking received' => [NotificationType::ChannelBookingReceived, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'channel booking cancelled' => [NotificationType::ChannelBookingCancelled, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'channel removal blocked' => [NotificationType::ChannelRemovalBlocked, ['mail', 'database'], ['mail' => true, 'database' => false], null],
    'online booking received' => [NotificationType::OnlineBookingReceived, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'online booking cancelled' => [NotificationType::OnlineBookingCancelled, ['mail', 'database'], ['mail' => true, 'database' => true], 'reservations.manage'],
    'nearby place removed' => [NotificationType::NearbyPlaceRemoved, ['database'], ['mail' => false, 'database' => false], null],
    'Chat handed over' => [NotificationType::AiThreadEscalated, ['mail', 'database'], ['mail' => true, 'database' => true], 'front-desk.view'],
    'AI assistant near its cap' => [NotificationType::AiCapNearlyReached, ['mail', 'database'], ['mail' => true, 'database' => true], 'settings.manage'],
    'new guest request' => [NotificationType::GuestRequestReceived, ['database'], ['mail' => false, 'database' => true], 'guest-requests.view'],
    'guest request assigned' => [NotificationType::GuestRequestAssigned, ['database'], ['mail' => false, 'database' => true], null],
    'guest asks to check out' => [NotificationType::CheckOutRequested, ['database'], ['mail' => false, 'database' => true], 'front-desk.check-out'],
    'guest asks for a refund' => [NotificationType::RefundRequested, ['database'], ['mail' => false, 'database' => true], 'payment.refund'],
    'guest checked in by themselves' => [NotificationType::SelfCheckedIn, ['database'], ['mail' => false, 'database' => true], 'front-desk.view'],
    'walk-in booked by a guest' => [NotificationType::WalkInBooked, ['database'], ['mail' => false, 'database' => true], 'reservations.manage'],
    'room assigned' => [NotificationType::RoomAssigned, ['database'], ['mail' => false, 'database' => true], null],
    'room needs maintenance' => [NotificationType::RoomNeedsMaintenance, ['database'], ['mail' => false, 'database' => true], 'rooms.block'],
    'OTA booking not matched' => [NotificationType::ChannelBookingNotMatched, ['database'], ['mail' => false, 'database' => true], 'reservations.manage'],
    'OTA cancellation not applied' => [NotificationType::ChannelCancellationNotApplied, ['database'], ['mail' => false, 'database' => true], 'reservations.manage'],
    'AI key failing' => [NotificationType::AiKeyFailing, ['database'], ['mail' => false, 'database' => true], 'settings.manage'],
    'local event coming' => [NotificationType::LocalEventComing, ['database'], ['mail' => false, 'database' => true], 'rates.manage'],
    'e-invoice rejected' => [NotificationType::EInvoiceRejected, ['database'], ['mail' => false, 'database' => true], 'einvoice.manage'],
    'accounting sync failed' => [NotificationType::AccountingSyncFailed, ['database'], ['mail' => false, 'database' => true], 'settings.manage'],
    'door key failed' => [NotificationType::DoorKeyFailed, ['database'], ['mail' => false, 'database' => true], 'front-desk.check-in'],
]);

test('notification enums expose labelled options', function () {
    expect(NotificationChannel::options())->toBe([
        ['value' => 'mail', 'label' => 'Email'],
        ['value' => 'database', 'label' => 'In-app'],
    ])->and(NotificationType::options())->toBe([
        ['value' => 'night_audit_completed', 'label' => 'Night audit completed'],
        ['value' => 'night_audit_exceptions', 'label' => 'Night audit exceptions'],
        ['value' => 'night_audit_failed', 'label' => 'Night audit failed'],
        ['value' => 'channel_booking_received', 'label' => 'Channel booking received'],
        ['value' => 'channel_booking_cancelled', 'label' => 'Channel booking cancelled'],
        ['value' => 'channel_removal_blocked', 'label' => 'Archive blocked by a channel'],
        ['value' => 'channel_booking_not_matched', 'label' => 'OTA room or rate not matched'],
        ['value' => 'channel_guest_message', 'label' => 'OTA guest message'],
        ['value' => 'channel_cancellation_not_applied', 'label' => 'OTA cancellation to check'],
        ['value' => 'online_booking_received', 'label' => 'Online booking received'],
        ['value' => 'online_booking_cancelled', 'label' => 'Online booking cancelled'],
        ['value' => 'online_refund_needs_attention', 'label' => 'Online refund needs attention'],
        ['value' => 'portal_booking_created', 'label' => 'Company portal booking'],
        ['value' => 'portal_booking_cancelled', 'label' => 'Company portal cancellation'],
        ['value' => 'portal_cancellation_requested', 'label' => 'Company cancellation request'],
        ['value' => 'payment_slip_received', 'label' => 'Company payment slip'],
        ['value' => 'guest_request_received', 'label' => 'New guest request'],
        ['value' => 'guest_request_assigned', 'label' => 'Guest request assigned to you'],
        ['value' => 'check_out_requested', 'label' => 'Guest asks to check out'],
        ['value' => 'refund_requested', 'label' => 'Guest asks for a refund'],
        ['value' => 'self_checked_in', 'label' => 'Guest checked in by themselves'],
        ['value' => 'walk_in_booked', 'label' => 'Walk-in booked by a guest'],
        ['value' => 'room_assigned', 'label' => 'Room assigned to you'],
        ['value' => 'room_needs_maintenance', 'label' => 'Room needs maintenance'],
        ['value' => 'registration_card_link', 'label' => 'Registration card link'],
        ['value' => 'ai_thread_escalated', 'label' => 'Chat handed over'],
        ['value' => 'ai_cap_nearly_reached', 'label' => 'AI assistant near its monthly cap'],
        ['value' => 'ai_key_failing', 'label' => 'AI key stopped working'],
        ['value' => 'einvoice_rejected', 'label' => 'e-Invoice rejected by LHDN'],
        ['value' => 'accounting_sync_failed', 'label' => 'Daily accounting sync failed'],
        ['value' => 'door_key_failed', 'label' => 'Door PIN or card failed'],
        ['value' => 'onboarding_reminder', 'label' => 'Onboarding reminder'],
        ['value' => 'go_live_approved', 'label' => 'Go-live approved'],
        ['value' => 'go_live_rejected', 'label' => 'Go-live sent back'],
        ['value' => 'support_access_used', 'label' => 'Money correction by support'],
        ['value' => 'dorm_strategy_changed', 'label' => 'Dorm strategy changed'],
        ['value' => 'nearby_place_removed', 'label' => 'Nearby place removed'],
        ['value' => 'email_health_warning', 'label' => 'Guest emails need a look'],
        ['value' => 'local_event_coming', 'label' => 'Upcoming local event'],
    ]);
});

test('default preferences return enabled Laravel channels', function () {
    $user = User::factory()->make();

    $channels = app(NotificationPreferences::class)->channelsFor($user, NotificationType::NightAuditCompleted);

    expect($channels)->toBe(['mail', 'database']);
});

test('property notifications queue after commit and recheck the selected channel', function () {
    $user = User::factory()->make();
    $notification = new TestPropertyNotification(NotificationType::RegistrationCardLink);

    expect($notification)->toBeInstanceOf(ShouldQueue::class)
        ->and($notification->afterCommit)->toBeTrue()
        ->and($notification->via($user))->toBe(['mail'])
        ->and($notification->shouldSend($user, 'mail'))->toBeTrue()
        ->and($notification->shouldSend($user, 'database'))->toBeFalse()
        ->and($notification->shouldSend($user, 'unknown'))->toBeFalse();
});

test('database notifications store their typed payload', function () {
    $user = User::factory()->create();

    $user->notifyNow(
        new TestPropertyNotification(NotificationType::NightAuditCompleted),
        ['database'],
    );

    $stored = $user->notifications()->sole();

    expect($stored->type)->toBe(TestPropertyNotification::class)
        ->and($stored->data)->toMatchArray([
            'message' => 'Test notification',
            'type' => 'night_audit_completed',
        ])
        ->and($stored->read_at)->toBeNull();
});
