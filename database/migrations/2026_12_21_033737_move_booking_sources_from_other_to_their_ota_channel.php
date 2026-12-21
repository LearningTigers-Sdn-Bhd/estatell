<?php

use App\Models\BookingSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Channel bookings were matched to an OTA channel by name only, so "BookingCom" went to Other and not to Booking.com.
 * Move each source on Other whose name is a real channel's name or Channex code to that channel. Its bookings stay on it.
 * When the property already has a source on the real channel, the used one takes its place if that one has no bookings
 * and was never changed, and it is on when either one was on. Otherwise the property keeps both, because merging them
 * would change bookings. New bookings then go to the real one, so it takes the OTA commission when it has none.
 */
return new class extends Migration
{
    public function up(): void
    {
        $channels = DB::table('ota_channels')->where('is_other', false)->orderBy('sort_order')->orderBy('id')->get(['id', 'code', 'name', 'channex_code']);
        $sources = DB::table('booking_sources')
            ->join('ota_channels', 'ota_channels.id', '=', 'booking_sources.ota_channel_id')
            ->where('ota_channels.is_other', true)
            ->whereNull('booking_sources.deleted_at')
            ->orderBy('booking_sources.id')
            ->get(['booking_sources.id', 'booking_sources.property_id', 'booking_sources.name', 'booking_sources.badge_letters', 'booking_sources.badge_color', 'booking_sources.sort_order', 'booking_sources.is_active', 'booking_sources.ota_commission_percent']);

        foreach ($sources as $source) {
            $name = mb_strtolower($source->name);
            $channel = $channels->first(fn (object $channel): bool => mb_strtolower($channel->name) === $name)
                ?? $channels->first(fn (object $channel): bool => mb_strtolower((string) $channel->channex_code) === $name);

            if ($channel === null) {
                continue;
            }

            $real = $this->live($source->property_id)->where('ota_channel_id', $channel->id)->first();
            $defaultColor = $this->defaultColor($channel->code);

            if ($real !== null) {
                $unchanged = in_array(mb_strtolower($real->name), [mb_strtolower($channel->name), mb_strtolower((string) $channel->channex_code)], true)
                    && $real->badge_color === $defaultColor
                    && $this->hasDefaultBadge($real->id, $real->name, $real->badge_letters)
                    && in_array((string) $real->ota_commission_percent, ['0.00', (string) $source->ota_commission_percent], true);

                if ($this->hasBookings($real->id) || ! $this->hasBookings($source->id) || ! $unchanged) {
                    $this->copyCommission($source, $real);

                    continue;
                }

                $this->remove($real->id, $source->id);
            }

            $defaultBadge = $this->hasDefaultBadge($source->id, $source->name, $source->badge_letters);
            $canRename = mb_strlen($channel->name) <= 60
                && ! $this->live($source->property_id)->where('id', '!=', $source->id)->whereRaw('lower(name) = ?', [mb_strtolower($channel->name)])->exists();

            DB::table('booking_sources')->where('id', $source->id)->update([
                'ota_channel_id' => $channel->id,
                'name' => $canRename ? $channel->name : $source->name,
                'uses_channel_logo' => $defaultBadge,
                'badge_color' => $defaultBadge && $source->badge_color === 'gray' ? $defaultColor : $source->badge_color,
                'is_active' => $source->is_active || ($real !== null && $real->is_active),
                'sort_order' => $real !== null && $real->is_active ? $real->sort_order : $source->sort_order,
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

    /** Owner statements deduct the commission of a booking's source, so a commission the property set is never replaced. */
    private function copyCommission(stdClass $from, stdClass $to): void
    {
        if ((string) $to->ota_commission_percent !== '0.00' || (string) $from->ota_commission_percent === '0.00') {
            return;
        }

        DB::table('booking_sources')->where('id', $to->id)->update(['ota_commission_percent' => $from->ota_commission_percent, 'updated_at' => now()]);
    }

    private function hasBookings(int $sourceId): bool
    {
        return DB::table('reservations')->where('booking_source_id', $sourceId)->exists();
    }

    /** Soft delete an empty source. Saved reservation views that filter on it filter on the source that replaces it. */
    private function remove(int $sourceId, int $replacementId): void
    {
        $viewIds = DB::table('reservation_view_booking_sources')->where('booking_source_id', $sourceId)->pluck('reservation_view_id');

        DB::table('reservation_view_booking_sources')->insertOrIgnore($viewIds
            ->map(fn (int $viewId): array => ['reservation_view_id' => $viewId, 'booking_source_id' => $replacementId])
            ->all());
        DB::table('reservation_view_booking_sources')->where('booking_source_id', $sourceId)->delete();
        DB::table('booking_sources')->where('id', $sourceId)->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    /** The color a new source on the channel starts with. */
    private function defaultColor(string $channelCode): string
    {
        return match ($channelCode) {
            'booking_com' => 'blue',
            'agoda' => 'red',
            'expedia' => 'amber',
            'airbnb' => 'pink',
            'hostelworld' => 'orange',
            default => 'gray',
        };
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
