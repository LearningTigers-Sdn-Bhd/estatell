<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Removing a table from the floor plan hides it and keeps the row, so past checks keep their table code. A removed
     * table's code is free to use again. See docs/34-native-pos/03-floors-and-orders.md.
     */
    public function up(): void
    {
        Schema::table('pos_tables', fn (Blueprint $table) => $table->softDeletes());

        DB::statement('DROP INDEX pos_tables_code_unique');
        DB::statement('CREATE UNIQUE INDEX pos_tables_code_unique ON pos_tables (pos_floor_id, upper(code)) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('LOCK TABLE pos_tables IN ACCESS EXCLUSIVE MODE');

        // Keep historical order links. The old schema needs globally unique codes within each floor.
        DB::table('pos_tables')->whereNotNull('deleted_at')->eachById(function (object $table): void {
            $others = DB::table('pos_tables')->where('pos_floor_id', $table->pos_floor_id)->where('id', '<>', $table->id);
            $code = $table->code;
            $suffix = $table->id;

            while ((clone $others)->whereRaw('upper(code) = upper(?)', [$code])->exists()) {
                $code = '~'.$suffix++;
            }

            DB::table('pos_tables')->where('id', $table->id)->update(['active' => false, 'code' => $code]);
        });

        DB::statement('DROP INDEX pos_tables_code_unique');
        DB::statement('CREATE UNIQUE INDEX pos_tables_code_unique ON pos_tables (pos_floor_id, upper(code))');

        Schema::table('pos_tables', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};
