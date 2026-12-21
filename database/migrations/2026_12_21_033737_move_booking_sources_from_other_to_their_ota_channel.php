<?php

use App\Models\BookingSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Channel bookings were matched to an OTA channel by name only, so "BookingCom" went to Other and not to Booking.com.
 * Move each source on Other whose name is a real channel's name or Channex code to that channel. Its bookings stay on it.
 * A property that already has a source on the real channel keeps both, because merging them would change bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        $channels = DB::table('ota_channels')->where('is_other', false)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'channex_code']);
        $sources = DB::table('booking_sources')
            ->join('ota_channels', 'ota_channels.id', '=', 'booking_sources.ota_channel_id')
            ->where('ota_channels.is_other', true)
            ->whereNull('booking_sources.deleted_at')
            ->orderBy('booking_sources.id')
            ->get(['booking_sources.id', 'booking_sources.property_id', 'booking_sources.name', 'booking_sources.badge_letters']);

        foreach ($sources as $source) {
            $name = mb_strtolower($source->name);
            $channel = $channels->first(fn (object $channel): bool => mb_strtolower($channel->name) === $name)
                ?? $channels->first(fn (object $channel): bool => mb_strtolower((string) $channel->channex_code) === $name);

            if ($channel === null || $this->live($source->property_id)->where('ota_channel_id', $channel->id)->exists()) {
                continue;
            }

            $canRename = mb_strlen($channel->name) <= 60
                && ! $this->live($source->property_id)->where('id', '!=', $source->id)->whereRaw('lower(name) = ?', [mb_strtolower($channel->name)])->exists();

            DB::table('booking_sources')->where('id', $source->id)->update([
                'ota_channel_id' => $channel->id,
                'name' => $canRename ? $channel->name : $source->name,
                'uses_channel_logo' => $this->hasDefaultBadge($source->id, $source->name, $source->badge_letters),
                'updated_at' => now(),
            ]);
        }
    }

    /** The moved sources are not marked, so they stay on their channel. */
    public function down(): void {}

    private function live(int $propertyId): Builder
    {
        return DB::table('booking_sources')->where('property_id', $propertyId)->whereNull('deleted_at');
    }

    /** The first letter or digit of the name and no uploaded logo, so the property did not choose the badge. */
    private function hasDefaultBadge(int $sourceId, string $name, ?string $letters): bool
    {
        preg_match('/[A-Za-z0-9]/', $name, $match);

        return $letters === strtoupper($match[0] ?? 'O')
            && ! DB::table('media')
                ->where('model_type', (new BookingSource)->getMorphClass())
                ->where('model_id', $sourceId)
                ->where('collection_name', 'booking_source_logo')
                ->exists();
    }
};
