<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The Main guest block, right after Rooms and shown, for every property that has no such row yet.
     * See docs/12-reservations/17-confirmation-letter.md#blocks.
     */
    public function up(): void
    {
        $this->check("'recipient', 'stay_dates', 'check_in_out_times', 'rooms', 'main_guest', 'rate_plan', 'inclusions', 'external_reference', 'total_price', 'deposit_paid', 'balance_due', 'cancellation_policy', 'payment_details', 'itinerary'");

        $properties = DB::table('confirmation_letter_blocks')->where('block', 'main_guest')->select('property_id');

        DB::table('confirmation_letter_blocks')
            ->where('block', 'rooms')
            ->whereNotIn('property_id', $properties)
            ->get(['property_id', 'position'])
            ->each(function (object $rooms): void {
                DB::table('confirmation_letter_blocks')
                    ->where('property_id', $rooms->property_id)
                    ->where('position', '>', $rooms->position)
                    ->increment('position');

                DB::table('confirmation_letter_blocks')->insert([
                    'property_id' => $rooms->property_id,
                    'block' => 'main_guest',
                    'visible' => true,
                    'position' => $rooms->position + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('confirmation_letter_blocks')->where('block', 'main_guest')->delete();

        $this->check("'recipient', 'stay_dates', 'check_in_out_times', 'rooms', 'rate_plan', 'inclusions', 'external_reference', 'total_price', 'deposit_paid', 'balance_due', 'cancellation_policy', 'payment_details', 'itinerary'");
    }

    private function check(string $blocks): void
    {
        DB::statement('ALTER TABLE confirmation_letter_blocks DROP CONSTRAINT confirmation_letter_blocks_block_check');
        DB::statement("ALTER TABLE confirmation_letter_blocks ADD CONSTRAINT confirmation_letter_blocks_block_check CHECK (block IN ({$blocks}))");
    }
};
