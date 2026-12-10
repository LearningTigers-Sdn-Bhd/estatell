<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A property can now rewrite the Payment reminder and Pre-arrival information too.
     * See docs/38-guest-emails/02-emails.md#built-in-emails.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE property_guest_emails DROP CONSTRAINT property_guest_emails_email_check');
        DB::statement("ALTER TABLE property_guest_emails ADD CONSTRAINT property_guest_emails_email_check CHECK (email IN ('booking_confirmation', 'concierge_stay_link', 'thank_you', 'e_invoice', 'payment_reminder', 'pre_arrival'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM property_guest_emails WHERE email IN ('payment_reminder', 'pre_arrival')");
        DB::statement('ALTER TABLE property_guest_emails DROP CONSTRAINT property_guest_emails_email_check');
        DB::statement("ALTER TABLE property_guest_emails ADD CONSTRAINT property_guest_emails_email_check CHECK (email IN ('booking_confirmation', 'concierge_stay_link', 'thank_you', 'e_invoice'))");
    }
};
