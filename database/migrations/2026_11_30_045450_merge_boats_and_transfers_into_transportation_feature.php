<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Boats and Transfers features become one Transportation feature whose value lists the modes the property uses:
 * Boats on adds `boat`, Transfers on adds `road`. A property with neither gets no row (the feature resolves to off).
 * See docs/24-transportation/07-transportation.md#build-order (step 8).
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const MODES = ['boats' => 'boat', 'transfers' => 'road'];

    public function up(): void
    {
        if (! Schema::hasTable('features')) {
            return;
        }

        DB::transaction(function (): void {
            $rows = DB::table('features')->whereIn('name', array_keys(self::MODES))->where('value', 'true')->get(['name', 'scope']);
            $now = now();

            foreach ($rows->groupBy('scope') as $scope => $features) {
                $names = $features->pluck('name')->all();
                $modes = array_values(array_filter(self::MODES, fn (string $mode, string $name): bool => in_array($name, $names, true), ARRAY_FILTER_USE_BOTH));

                DB::table('features')->updateOrInsert(
                    ['name' => 'transportation', 'scope' => $scope],
                    ['value' => json_encode($modes), 'created_at' => $now, 'updated_at' => $now],
                );
            }

            DB::table('features')->whereIn('name', array_keys(self::MODES))->delete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('features')) {
            return;
        }

        DB::transaction(function (): void {
            $rows = DB::table('features')->where('name', 'transportation')->get(['scope', 'value']);
            $now = now();

            foreach ($rows as $row) {
                $modes = json_decode($row->value, true);

                foreach (self::MODES as $name => $mode) {
                    if (is_array($modes) && in_array($mode, $modes, true)) {
                        DB::table('features')->updateOrInsert(
                            ['name' => $name, 'scope' => $row->scope],
                            ['value' => 'true', 'created_at' => $now, 'updated_at' => $now],
                        );
                    }
                }
            }

            DB::table('features')->where('name', 'transportation')->delete();
        });
    }
};
