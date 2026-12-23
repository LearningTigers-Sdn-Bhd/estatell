<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turns the MarketCalendar feature on for every property that exists now. Holidays and events were always on before the
 * flag, and the feature is off by default, so without this those properties would lose them. Rows go straight into
 * Pennant's table with the same name and scope the feature uses (`market-calendar`, `property:{id}`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('properties')->orderBy('id')->chunkById(500, function ($properties) use ($now): void {
            DB::table('features')->upsert(
                $properties->map(fn (object $property): array => [
                    'name' => 'market-calendar',
                    'scope' => "property:{$property->id}",
                    'value' => 'true',
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all(),
                ['name', 'scope'],
                ['value', 'updated_at'],
            );
        });
    }

    public function down(): void
    {
        DB::table('features')->where('name', 'market-calendar')->delete();
    }
};
