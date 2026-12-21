<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * OTA guest chats (Booking.com, Expedia) read from the channel manager, and staff replies. The text and the guest
     * name are encrypted and deleted 90 days after the stay. See docs/21-channels/10-guest-messages.md.
     */
    public function up(): void
    {
        Schema::create('channel_message_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->string('external_thread_id', 64)->unique();
            $table->string('external_booking_id', 64)->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 40);
            $table->text('guest_name')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->string('last_sender', 20)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamp('text_purged_at')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'last_message_at']);
        });

        Schema::create('channel_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_message_thread_id')->constrained()->cascadeOnDelete();
            $table->string('external_message_id', 64)->unique();
            $table->string('sender', 20);
            $table->text('body')->nullable();
            $table->unsignedSmallInteger('attachment_count')->default(0);
            $table->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['channel_message_thread_id', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_messages');
        Schema::dropIfExists('channel_message_threads');
    }
};
