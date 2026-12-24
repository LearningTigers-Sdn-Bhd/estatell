<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sets the Hotelbeds connection on the Hotelbeds channel an admin already added, or adds the channel at the end of the
 * list. No property is connected: that needs the hotel's own login. A new install has no channels yet, and
 * `OtaChannelSeeder` adds them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('ota_channels')->doesntExist() || DB::table('ota_channels')->where('channex_code', 'Hotelbeds')->exists()) {
            return;
        }

        $channel = DB::table('ota_channels')
            ->where('is_other', false)
            ->where(fn ($query) => $query
                ->whereRaw("regexp_replace(lower(name), '[^a-z0-9]', '', 'g') = 'hotelbeds'")
                ->orWhereRaw("replace(code, '_', '') = 'hotelbeds'"))
            ->orderByDesc('is_active')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();

        if ($channel === null) {
            DB::table('ota_channels')->insert([
                'code' => 'hotelbeds',
                'name' => 'Hotelbeds',
                'channex_code' => 'Hotelbeds',
                'sort_order' => ((int) DB::table('ota_channels')->max('sort_order')) + 1,
                'is_active' => true,
                'is_other' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return;
        }

        // A connection an admin chose stays.
        if ($channel->channex_code === null) {
            DB::table('ota_channels')->where('id', $channel->id)->update(['channex_code' => 'Hotelbeds', 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Whether the channel was added or only updated is not kept, and logins may use it by now.
    }
};
