<?php

use App\Models\BookingSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An OTA source can show the logo a platform admin uploads for its channel. Existing sources on a real channel start
 * with it, unless the property uploaded a logo, chose an icon or changed the default letter. The default letter is the
 * first letter or digit of the source's name, or of the channel's name when the source was renamed later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_sources', function (Blueprint $table): void {
            $table->boolean('uses_channel_logo')->default(false);
        });

        DB::statement("ALTER TABLE booking_sources ADD CONSTRAINT booking_sources_channel_logo_check CHECK (NOT uses_channel_logo OR type = 'ota')");

        DB::update(<<<'SQL'
            UPDATE booking_sources SET uses_channel_logo = true
            FROM ota_channels
            WHERE ota_channels.id = booking_sources.ota_channel_id
                AND booking_sources.type = 'ota'
                AND NOT ota_channels.is_other
                AND booking_sources.badge_letters IN (
                    COALESCE(upper(substring(booking_sources.name from '[A-Za-z0-9]')), 'O'),
                    COALESCE(upper(substring(ota_channels.name from '[A-Za-z0-9]')), 'O')
                )
                AND NOT EXISTS (
                    SELECT 1 FROM media
                    WHERE media.model_type = ? AND media.model_id = booking_sources.id AND media.collection_name = ?
                )
            SQL, [(new BookingSource)->getMorphClass(), 'booking_source_logo']);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE booking_sources DROP CONSTRAINT booking_sources_channel_logo_check');

        Schema::table('booking_sources', fn (Blueprint $table) => $table->dropColumn('uses_channel_logo'));
    }
};
