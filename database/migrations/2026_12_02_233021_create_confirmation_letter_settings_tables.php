<?php

use App\Actions\Reservations\SeedConfirmationLetter;
use App\Models\Property;
use App\Services\Property\CountryProfiles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The confirmation letter's title and its blocks: which show, in what order. Every property gets the defaults,
     * and its default letter when it has a type.
     * See docs/12-reservations/17-confirmation-letter.md#data-model.
     */
    public function up(): void
    {
        Schema::create('confirmation_letter_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('title')->default('booking_confirmation');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE confirmation_letter_settings ADD CONSTRAINT confirmation_letter_settings_title_check CHECK (title IN ('booking_confirmation', 'confirmation_letter', 'reservation_confirmation'))");

        Schema::create('confirmation_letter_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('block');
            $table->boolean('visible');
            $table->unsignedSmallInteger('position');
            $table->timestamps();
            $table->unique(['property_id', 'block']);
        });

        DB::statement("ALTER TABLE confirmation_letter_blocks ADD CONSTRAINT confirmation_letter_blocks_block_check CHECK (block IN ('recipient', 'stay_dates', 'check_in_out_times', 'rooms', 'main_guest', 'rate_plan', 'inclusions', 'external_reference', 'total_price', 'deposit_paid', 'balance_due', 'cancellation_policy', 'payment_details', 'itinerary'))");
        DB::statement("ALTER TABLE confirmation_letter_blocks ADD CONSTRAINT confirmation_letter_blocks_stay_dates_visible_check CHECK (block <> 'stay_dates' OR visible)");

        Property::query()->orderBy('id')->each(
            fn (Property $property) => app(SeedConfirmationLetter::class)($property, profile: $property->country_code === null ? null : CountryProfiles::for($property->country_code)),
        );
    }

    /**
     * Reverse the migrations. The letters stay, as documents of their own kind.
     */
    public function down(): void
    {
        Schema::dropIfExists('confirmation_letter_blocks');
        Schema::dropIfExists('confirmation_letter_settings');
    }
};
