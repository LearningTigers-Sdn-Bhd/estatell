<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hidden_notification_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature');
            $table->timestamps();

            $table->unique(['user_id', 'feature']);
        });

        $features = "'night_audit', 'channel_manager', 'booking_website', 'company_portal', 'guest_requests', 'self_check_in', 'housekeeping', 'ai_assistant', 'pos', 'finance', 'door_locks', 'account_and_setup'";

        DB::statement("ALTER TABLE hidden_notification_features ADD CONSTRAINT hidden_notification_features_feature_check CHECK (feature IN ({$features}))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hidden_notification_features');
    }
};
