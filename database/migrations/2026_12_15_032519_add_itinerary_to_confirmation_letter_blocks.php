<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string BLOCKS = "'recipient', 'stay_dates', 'check_in_out_times', 'rooms', 'main_guest', 'rate_plan', 'inclusions', 'external_reference', 'total_price', 'deposit_paid', 'balance_due', 'cancellation_policy', 'payment_details'";

    /**
     * The Your trip block (`itinerary`), shown, right before Total price, for every property that has no such row yet.
     * It prints only for a reservation in a trip. See docs/12-reservations/17-confirmation-letter.md#blocks.
     */
    public function up(): void
    {
        $this->check(self::BLOCKS.", 'itinerary'");

        $properties = DB::table('confirmation_letter_blocks')->where('block', 'itinerary')->select('property_id');

        DB::table('confirmation_letter_blocks')
            ->where('block', 'total_price')
            ->whereNotIn('property_id', $properties)
            ->get(['property_id', 'position'])
            ->each(function (object $total): void {
                DB::table('confirmation_letter_blocks')
                    ->where('property_id', $total->property_id)
                    ->where('position', '>=', $total->position)
                    ->increment('position');

                DB::table('confirmation_letter_blocks')->insert([
                    'property_id' => $total->property_id,
                    'block' => 'itinerary',
                    'visible' => true,
                    'position' => $total->position,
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
        DB::table('confirmation_letter_blocks')->where('block', 'itinerary')->delete();

        $this->check(self::BLOCKS);
    }

    private function check(string $blocks): void
    {
        DB::statement('ALTER TABLE confirmation_letter_blocks DROP CONSTRAINT confirmation_letter_blocks_block_check');
        DB::statement("ALTER TABLE confirmation_letter_blocks ADD CONSTRAINT confirmation_letter_blocks_block_check CHECK (block IN ({$blocks}))");
    }
};
