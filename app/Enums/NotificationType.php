<?php

namespace App\Enums;

enum NotificationType: string
{
    case NightAuditCompleted = 'night_audit_completed';
    case NightAuditExceptions = 'night_audit_exceptions';
    case NightAuditFailed = 'night_audit_failed';
    case ChannelBookingReceived = 'channel_booking_received';
    case ChannelBookingCancelled = 'channel_booking_cancelled';
    case ChannelRemovalBlocked = 'channel_removal_blocked';
    case ChannelBookingNotMatched = 'channel_booking_not_matched';
    case ChannelGuestMessage = 'channel_guest_message';
    case ChannelCancellationNotApplied = 'channel_cancellation_not_applied';
    case OnlineBookingReceived = 'online_booking_received';
    case OnlineBookingCancelled = 'online_booking_cancelled';
    case OnlineRefundNeedsAttention = 'online_refund_needs_attention';
    case PortalBookingCreated = 'portal_booking_created';
    case PortalBookingCancelled = 'portal_booking_cancelled';
    case PortalCancellationRequested = 'portal_cancellation_requested';
    case PaymentSlipReceived = 'payment_slip_received';
    case GuestRequestReceived = 'guest_request_received';
    case GuestRequestAssigned = 'guest_request_assigned';
    case CheckOutRequested = 'check_out_requested';
    case RefundRequested = 'refund_requested';
    case SelfCheckedIn = 'self_checked_in';
    case WalkInBooked = 'walk_in_booked';
    case RoomAssigned = 'room_assigned';
    case RoomNeedsMaintenance = 'room_needs_maintenance';
    case RegistrationCardLink = 'registration_card_link';
    case AiThreadEscalated = 'ai_thread_escalated';
    case AiCapNearlyReached = 'ai_cap_nearly_reached';
    case AiKeyFailing = 'ai_key_failing';
    case EInvoiceRejected = 'einvoice_rejected';
    case AccountingSyncFailed = 'accounting_sync_failed';
    case DoorKeyFailed = 'door_key_failed';
    case OnboardingReminder = 'onboarding_reminder';
    case GoLiveApproved = 'go_live_approved';
    case GoLiveRejected = 'go_live_rejected';
    case SupportAccessUsed = 'support_access_used';
    case DormStrategyChanged = 'dorm_strategy_changed';
    case NearbyPlaceRemoved = 'nearby_place_removed';
    case EmailHealthWarning = 'email_health_warning';
    case LocalEventComing = 'local_event_coming';

    public function label(): string
    {
        return match ($this) {
            self::NightAuditCompleted => __('Night audit completed'),
            self::NightAuditExceptions => __('Night audit exceptions'),
            self::NightAuditFailed => __('Night audit failed'),
            self::RegistrationCardLink => __('Registration card link'),
            self::OnboardingReminder => __('Onboarding reminder'),
            self::DormStrategyChanged => __('Dorm strategy changed'),
            self::SupportAccessUsed => __('Money correction by support'),
            self::GoLiveApproved => __('Go-live approved'),
            self::GoLiveRejected => __('Go-live sent back'),
            self::PortalBookingCreated => __('Company portal booking'),
            self::PortalBookingCancelled => __('Company portal cancellation'),
            self::PortalCancellationRequested => __('Company cancellation request'),
            self::ChannelBookingReceived => __('Channel booking received'),
            self::ChannelBookingCancelled => __('Channel booking cancelled'),
            self::ChannelRemovalBlocked => __('Archive blocked by a channel'),
            self::ChannelBookingNotMatched => __('OTA room or rate not matched'),
            self::ChannelGuestMessage => __('OTA guest message'),
            self::ChannelCancellationNotApplied => __('OTA cancellation to check'),
            self::PaymentSlipReceived => __('Company payment slip'),
            self::NearbyPlaceRemoved => __('Nearby place removed'),
            self::OnlineBookingReceived => __('Online booking received'),
            self::OnlineRefundNeedsAttention => __('Online refund needs attention'),
            self::OnlineBookingCancelled => __('Online booking cancelled'),
            self::GuestRequestReceived => __('New guest request'),
            self::GuestRequestAssigned => __('Guest request assigned to you'),
            self::CheckOutRequested => __('Guest asks to check out'),
            self::RefundRequested => __('Guest asks for a refund'),
            self::SelfCheckedIn => __('Guest checked in by themselves'),
            self::WalkInBooked => __('Walk-in booked by a guest'),
            self::RoomAssigned => __('Room assigned to you'),
            self::RoomNeedsMaintenance => __('Room needs maintenance'),
            self::AiThreadEscalated => __('Chat handed over'),
            self::AiCapNearlyReached => __('AI assistant near its monthly cap'),
            self::EmailHealthWarning => __('Guest emails need a look'),
            self::LocalEventComing => __('Upcoming local event'),
            self::AiKeyFailing => __('AI key stopped working'),
            self::EInvoiceRejected => __('e-Invoice rejected by LHDN'),
            self::AccountingSyncFailed => __('Daily accounting sync failed'),
            self::DoorKeyFailed => __('Door PIN or card failed'),
        };
    }

    /**
     * The heading it is listed under on the notification settings pages: its feature, as in the in-app list, so both
     * use the same headings. The guest-only registration card link is listed under Guests.
     */
    public function group(): string
    {
        return $this->feature()?->label() ?? __('Guests');
    }

    /**
     * The feature the in-app list files it under. Null for a type that is never saved for staff.
     */
    public function feature(): ?NotificationFeature
    {
        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions, self::NightAuditFailed => NotificationFeature::NightAudit,
            self::ChannelBookingReceived, self::ChannelBookingCancelled, self::ChannelRemovalBlocked, self::ChannelBookingNotMatched, self::ChannelCancellationNotApplied, self::ChannelGuestMessage => NotificationFeature::ChannelManager,
            self::OnlineBookingReceived, self::OnlineBookingCancelled, self::OnlineRefundNeedsAttention, self::NearbyPlaceRemoved => NotificationFeature::BookingWebsite,
            self::PortalBookingCreated, self::PortalBookingCancelled, self::PortalCancellationRequested, self::PaymentSlipReceived => NotificationFeature::CompanyPortal,
            self::GuestRequestReceived, self::GuestRequestAssigned, self::CheckOutRequested, self::RefundRequested => NotificationFeature::GuestRequests,
            self::SelfCheckedIn, self::WalkInBooked => NotificationFeature::SelfCheckIn,
            self::RoomAssigned, self::RoomNeedsMaintenance => NotificationFeature::Housekeeping,
            self::AiThreadEscalated, self::AiCapNearlyReached, self::AiKeyFailing => NotificationFeature::AiAssistant,
            self::EInvoiceRejected, self::AccountingSyncFailed => NotificationFeature::Finance,
            self::DoorKeyFailed => NotificationFeature::DoorLocks,
            self::OnboardingReminder, self::GoLiveApproved, self::GoLiveRejected, self::SupportAccessUsed, self::DormStrategyChanged, self::EmailHealthWarning, self::LocalEventComing => NotificationFeature::AccountAndSetup,
            self::RegistrationCardLink => null,
        };
    }

    /**
     * One line on when it is sent and who gets it, for the notification settings pages.
     */
    public function description(): string
    {
        return match ($this) {
            self::NightAuditCompleted => __('The night audit closed the day. To staff who receive the audit report.'),
            self::NightAuditExceptions => __('The night audit found items to check. To staff who receive the audit report.'),
            self::NightAuditFailed => __('The night audit stopped with an error. To staff who can run the audit.'),
            self::ChannelBookingReceived => __('A booking came in from an OTA. To staff who manage reservations.'),
            self::ChannelBookingCancelled => __('An OTA booking was cancelled. To staff who manage reservations.'),
            self::ChannelRemovalBlocked => __('An archive was stopped because an OTA still uses it. To the staff member who archived.'),
            self::ChannelBookingNotMatched => __('An OTA booking was not saved because its room or rate is not linked. To staff who manage reservations.'),
            self::ChannelGuestMessage => __('A guest wrote on Booking.com or Expedia. To staff who reply to OTA guests.'),
            self::ChannelCancellationNotApplied => __('An OTA cancelled a booking or a room, and Estatell could not cancel it here or had to choose the room. To staff who manage reservations.'),
            self::OnlineBookingReceived => __('A guest booked on your booking website. To staff who manage reservations.'),
            self::OnlineBookingCancelled => __('A guest cancelled on your booking website. To staff who manage reservations.'),
            self::OnlineRefundNeedsAttention => __('An online refund failed or a late payment was refunded. To staff who can refund.'),
            self::PortalBookingCreated => __('A company booked through its portal. To staff who manage reservations.'),
            self::PortalBookingCancelled => __('A company cancelled a portal booking. To staff who manage reservations.'),
            self::PortalCancellationRequested => __('A company asked to cancel a booking. To staff who manage reservations.'),
            self::PaymentSlipReceived => __('A company uploaded a payment slip. To staff who record city ledger payments.'),
            self::GuestRequestReceived => __('A guest sent a request from their stay page. To staff who view guest requests.'),
            self::GuestRequestAssigned => __('Someone gave you a guest request. To the person it is assigned to.'),
            self::CheckOutRequested => __('A guest asked the front desk to check them out. To staff who check out guests.'),
            self::RefundRequested => __('A guest asked for a refund after check-out. To staff who can refund.'),
            self::SelfCheckedIn => __('A guest checked in on a kiosk or their stay page. To front desk staff.'),
            self::WalkInBooked => __('A guest booked a walk-in on a kiosk or the concierge page. To staff who manage reservations.'),
            self::RoomAssigned => __('Someone gave you rooms to clean. To the housekeeper.'),
            self::RoomNeedsMaintenance => __('Housekeeping flagged a room for maintenance. To staff who can block rooms.'),
            self::RegistrationCardLink => __('The link to fill in the registration card. To the guest.'),
            self::AiThreadEscalated => __('The AI assistant handed a chat to staff. To front desk staff.'),
            self::AiCapNearlyReached => __('AI assistant spend reached 80% of the monthly cap. To staff who manage settings.'),
            self::EmailHealthWarning => __('Guest emails bounced, got spam reports or looked like promotions this week. At most once a week. To staff who manage settings.'),
            self::LocalEventComing => __('An event near the property is coming, so rates may need a change. 60 and 14 days before. To staff who manage rates.'),
            self::AiKeyFailing => __('OpenAI refused the AI assistant key. To staff who manage settings.'),
            self::EInvoiceRejected => __('LHDN rejected an e-invoice, or it did not reach LHDN. To staff who manage e-invoices.'),
            self::AccountingSyncFailed => __('The daily journal was not sent to your accounting software. To staff who manage settings.'),
            self::DoorKeyFailed => __('A guest\'s door PIN or card could not be made. To staff who check in guests.'),
            self::OnboardingReminder => __('Setup steps are still open. To the owner.'),
            self::GoLiveApproved => __('The property was approved to go live. To the owner.'),
            self::GoLiveRejected => __('The go-live request was sent back with notes. To the owner.'),
            self::SupportAccessUsed => __('Support made a money correction while viewing the property. To the owner.'),
            self::DormStrategyChanged => __('The dorm bed strategy was changed. To the owner.'),
            self::NearbyPlaceRemoved => __('A nearby place was removed from your booking website. To the owner.'),
        };
    }

    /**
     * Lucide icon name for the notification settings pages.
     */
    public function icon(): string
    {
        return match ($this) {
            self::NightAuditCompleted => 'circle-check',
            self::NightAuditExceptions => 'triangle-alert',
            self::NightAuditFailed => 'circle-x',
            self::ChannelBookingReceived, self::OnlineBookingReceived, self::PortalBookingCreated => 'calendar-plus',
            self::ChannelBookingCancelled, self::OnlineBookingCancelled, self::PortalBookingCancelled => 'calendar-x',
            self::ChannelRemovalBlocked => 'archive-x',
            self::ChannelBookingNotMatched => 'unlink',
            self::ChannelGuestMessage => 'message-circle',
            self::ChannelCancellationNotApplied => 'calendar-x',
            self::OnlineRefundNeedsAttention => 'banknote-x',
            self::PortalCancellationRequested => 'calendar-clock',
            self::PaymentSlipReceived => 'receipt',
            self::GuestRequestReceived => 'concierge-bell',
            self::GuestRequestAssigned => 'user-check',
            self::CheckOutRequested => 'log-out',
            self::RefundRequested => 'hand-coins',
            self::SelfCheckedIn => 'log-in',
            self::WalkInBooked => 'user-plus',
            self::RoomAssigned => 'spray-can',
            self::RoomNeedsMaintenance => 'wrench',
            self::RegistrationCardLink => 'id-card',
            self::AiThreadEscalated => 'messages-square',
            self::AiCapNearlyReached => 'gauge',
            self::EmailHealthWarning => 'mail-warning',
            self::LocalEventComing => 'calendar-clock',
            self::AiKeyFailing => 'key-round',
            self::EInvoiceRejected => 'file-x',
            self::AccountingSyncFailed => 'refresh-cw-off',
            self::DoorKeyFailed => 'lock-keyhole',
            self::OnboardingReminder => 'list-checks',
            self::GoLiveApproved => 'rocket',
            self::GoLiveRejected => 'undo-2',
            self::SupportAccessUsed => 'life-buoy',
            self::DormStrategyChanged => 'bed-double',
            self::NearbyPlaceRemoved => 'map-pin-off',
        };
    }

    /**
     * The colour of its icon in the in-app list: danger when something failed, warning when something needs a check,
     * neutral otherwise. The title always says it too.
     */
    public function tone(): string
    {
        return match ($this) {
            self::NightAuditFailed, self::OnlineRefundNeedsAttention, self::ChannelBookingNotMatched, self::ChannelCancellationNotApplied, self::AiKeyFailing, self::EInvoiceRejected, self::AccountingSyncFailed, self::DoorKeyFailed => 'danger',
            self::NightAuditExceptions, self::ChannelRemovalBlocked, self::PortalCancellationRequested, self::AiCapNearlyReached, self::EmailHealthWarning, self::GoLiveRejected, self::RoomNeedsMaintenance => 'warning',
            default => 'neutral',
        };
    }

    /**
     * @return list<NotificationChannel>
     */
    public function channels(): array
    {
        return match ($this) {
            self::RegistrationCardLink => [NotificationChannel::Mail],
            self::ChannelGuestMessage, self::SupportAccessUsed, self::NearbyPlaceRemoved, self::GuestRequestReceived, self::GuestRequestAssigned, self::CheckOutRequested, self::RefundRequested, self::SelfCheckedIn, self::WalkInBooked, self::RoomAssigned, self::RoomNeedsMaintenance, self::ChannelBookingNotMatched, self::ChannelCancellationNotApplied, self::AiKeyFailing, self::EInvoiceRejected, self::AccountingSyncFailed, self::DoorKeyFailed, self::LocalEventComing => [NotificationChannel::Database],
            default => [NotificationChannel::Mail, NotificationChannel::Database],
        };
    }

    public function defaultEnabled(NotificationChannel $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    public function canOptOut(NotificationChannel $channel): bool
    {
        if (! $this->defaultEnabled($channel)) {
            return false;
        }

        return match ($this) {
            self::RegistrationCardLink => false,
            self::NightAuditFailed, self::SupportAccessUsed, self::NearbyPlaceRemoved, self::GoLiveApproved, self::GoLiveRejected, self::PortalCancellationRequested, self::ChannelRemovalBlocked => $channel === NotificationChannel::Mail,
            default => true,
        };
    }

    public function recipientPermission(): ?string
    {
        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions => 'night-audit.receive-report',
            self::NightAuditFailed => 'night-audit.run',
            self::PaymentSlipReceived => 'city-ledger.payment',
            self::PortalBookingCreated, self::PortalBookingCancelled, self::PortalCancellationRequested, self::ChannelBookingReceived, self::ChannelBookingCancelled, self::OnlineBookingReceived, self::OnlineBookingCancelled, self::WalkInBooked, self::ChannelBookingNotMatched, self::ChannelCancellationNotApplied => 'reservations.manage',
            self::GuestRequestReceived => 'guest-requests.view',
            self::CheckOutRequested => 'front-desk.check-out',
            self::RefundRequested => 'payment.refund',
            self::OnlineRefundNeedsAttention => 'payment.refund',
            self::AiThreadEscalated, self::SelfCheckedIn => 'front-desk.view',
            self::ChannelGuestMessage => 'channel.reply',
            self::AiCapNearlyReached, self::AiKeyFailing, self::AccountingSyncFailed, self::EmailHealthWarning => 'settings.manage',
            self::LocalEventComing => 'rates.manage',
            self::EInvoiceRejected => 'einvoice.manage',
            self::DoorKeyFailed => 'front-desk.check-in',
            self::RoomNeedsMaintenance => 'rooms.block',
            default => null,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type): array => ['value' => $type->value, 'label' => $type->label()],
            self::cases(),
        );
    }
}
