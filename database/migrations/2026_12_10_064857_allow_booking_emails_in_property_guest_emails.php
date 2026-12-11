<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * A property can now rewrite Booking confirmation, Concierge stay link and Thank you, as well as the e-invoice
     * email. See docs/38-guest-emails/02-emails.md#built-in-emails.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE property_guest_emails DROP CONSTRAINT property_guest_emails_email_check');
        DB::statement("ALTER TABLE property_guest_emails ADD CONSTRAINT property_guest_emails_email_check CHECK (email IN ('booking_confirmation', 'concierge_stay_link', 'thank_you', 'e_invoice'))");
    }

    public function down(): void
    {
        DB::statement("DELETE FROM property_guest_emails WHERE email <> 'e_invoice'");
        DB::statement('ALTER TABLE property_guest_emails DROP CONSTRAINT property_guest_emails_email_check');
        DB::statement("ALTER TABLE property_guest_emails ADD CONSTRAINT property_guest_emails_email_check CHECK (email IN ('e_invoice'))");
    }
};
