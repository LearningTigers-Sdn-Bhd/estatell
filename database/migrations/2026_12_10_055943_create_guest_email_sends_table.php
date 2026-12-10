<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per guest email, with the copy as the guest got it. See docs/38-guest-emails/04-sent-emails.md#storage.
     */
    public function up(): void
    {
        Schema::create('guest_email_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 40);
            $table->text('recipients');
            $table->text('recipient');
            $table->unsignedSmallInteger('recipient_count');
            $table->string('from_address', 254);
            $table->string('subject', 200);
            $table->text('body_html');
            $table->foreignId('mail_event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->string('error')->nullable();
            $table->decimal('content_score', 3, 1)->nullable();
            $table->boolean('marketing')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['property_id', 'sent_at']);
            $table->index('reservation_id');
            $table->index(['property_id', 'email', 'sent_at']);
        });

        DB::statement("ALTER TABLE guest_email_sends ADD CONSTRAINT guest_email_sends_status_check CHECK (status IN ('queued', 'skipped', 'failed', 'sent'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_email_sends');
    }
};
