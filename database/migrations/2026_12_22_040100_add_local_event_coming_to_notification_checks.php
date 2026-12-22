<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The upcoming local event notification, so a property and a user can save settings for it.
 * See docs/08-rates/05-market-calendar.md#reminders.
 */
return new class extends Migration
{
    private const string OLD_TYPES = "'night_audit_completed', 'night_audit_exceptions', 'night_audit_failed', 'registration_card_link', 'onboarding_reminder', 'dorm_strategy_changed', 'support_access_used', 'go_live_approved', 'go_live_rejected', 'portal_booking_created', 'portal_booking_cancelled', 'portal_cancellation_requested', 'channel_booking_received', 'channel_booking_cancelled', 'channel_removal_blocked', 'nearby_place_removed', 'online_booking_received', 'online_refund_needs_attention', 'online_booking_cancelled', 'ai_thread_escalated', 'ai_cap_nearly_reached', 'payment_slip_received', 'guest_request_received', 'guest_request_assigned', 'check_out_requested', 'refund_requested', 'self_checked_in', 'walk_in_booked', 'room_assigned', 'room_needs_maintenance', 'channel_booking_not_matched', 'ai_key_failing', 'einvoice_rejected', 'accounting_sync_failed', 'door_key_failed', 'email_health_warning', 'channel_cancellation_not_applied', 'channel_guest_message'";

    private const array ADDED = ['local_event_coming'];

    public function up(): void
    {
        $this->replaceTypeChecks(self::OLD_TYPES.", '".implode("', '", self::ADDED)."'");
    }

    public function down(): void
    {
        DB::table('property_notification_settings')->whereIn('type', self::ADDED)->delete();
        DB::table('user_notification_preferences')->whereIn('type', self::ADDED)->delete();

        $this->replaceTypeChecks(self::OLD_TYPES);
    }

    private function replaceTypeChecks(string $types): void
    {
        foreach (['property_notification_settings', 'user_notification_preferences'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$table}_type_check");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_type_check CHECK (type IN ({$types}))");
        }
    }
};
