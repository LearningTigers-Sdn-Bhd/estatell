<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per reminder and target date of a reservation, written before the reminder is sent, so a second run
     * cannot send it twice. `outcome` stays empty until the run finishes. See docs/38-guest-emails/05-automatic-emails.md#storage.
     */
    public function up(): void
    {
        Schema::create('guest_email_reminder_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('email', 40);
            $table->date('target_date');
            $table->string('outcome', 10)->nullable();
            $table->string('skip_reason', 20)->nullable();
            $table->foreignId('guest_email_send_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('ran_at');

            $table->unique(['reservation_id', 'email', 'target_date']);
            $table->index(['property_id', 'ran_at']);
        });

        DB::statement("ALTER TABLE guest_email_reminder_runs ADD CONSTRAINT guest_email_reminder_runs_email_check CHECK (email IN ('payment_reminder', 'pre_arrival'))");
        DB::statement("ALTER TABLE guest_email_reminder_runs ADD CONSTRAINT guest_email_reminder_runs_outcome_check CHECK (outcome IN ('sent', 'skipped'))");
        DB::statement('ALTER TABLE guest_email_reminder_runs ADD CONSTRAINT guest_email_reminder_runs_skip_reason_check CHECK ((outcome = \'skipped\') = (skip_reason IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_email_reminder_runs');
    }
};
