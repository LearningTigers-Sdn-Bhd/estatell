<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Turns the MykadReader feature on for every property that exists now. The reader was always on before the flag, and
 * the feature is off by default, so without this those properties would lose the MyKad chip and the guest-row toggles.
 * Rows go straight into Pennant's table with the same name and scope the feature uses (`mykad-reader`, `property:{id}`).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('properties')->orderBy('id')->chunkById(500, function ($properties) use ($now): void {
            DB::table('features')->upsert(
                $properties->map(fn (object $property): array => [
                    'name' => 'mykad-reader',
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
        DB::table('features')->where('name', 'mykad-reader')->delete();
    }
};
