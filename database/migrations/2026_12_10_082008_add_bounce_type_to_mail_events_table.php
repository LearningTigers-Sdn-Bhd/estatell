<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a bounced message bounced, from MillionSend's `data.bounce.type`: only `permanent` is a hard bounce.
     * Sending health counts hard bounces. See docs/38-guest-emails/06-sending.md#sending-health.
     */
    public function up(): void
    {
        Schema::table('mail_events', function (Blueprint $table) {
            $table->string('bounce_type', 20)->nullable()->after('status');
        });

        DB::statement("ALTER TABLE mail_events ADD CONSTRAINT mail_events_bounce_type_check CHECK (bounce_type IN ('permanent', 'transient', 'undetermined'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE mail_events DROP CONSTRAINT mail_events_bounce_type_check');

        Schema::table('mail_events', function (Blueprint $table) {
            $table->dropColumn('bounce_type');
        });
    }
};
