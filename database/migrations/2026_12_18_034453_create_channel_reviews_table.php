<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * OTA guest reviews (Booking.com, Expedia) read from the channel manager, and the hotel's reply. `payload` is the
     * raw provider review: the category scores are read from it. See docs/21-channels/11-reviews.md.
     */
    public function up(): void
    {
        Schema::create('channel_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_property_id')->constrained()->cascadeOnDelete();
            $table->string('external_review_id', 64)->unique();
            $table->string('ota', 40);
            $table->string('ota_reservation_code', 64)->nullable();
            $table->foreignId('reservation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_name')->nullable();
            $table->decimal('overall_score', 4, 1)->nullable();
            $table->text('content')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->foreignId('replied_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reply_error')->nullable();
            $table->timestamp('received_at');
            $table->timestamp('expires_at')->nullable();
            $table->jsonb('payload');
            $table->timestamps();

            $table->index(['property_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('channel_reviews');
    }
};
