<?php

namespace App\Data\Reservations;

use App\Models\BookingSource;
use Spatie\LaravelData\Data;

/**
 * One row of Settings → Booking sources. Expects the `otaChannel.media` and `media` relations to be loaded.
 */
class BookingSourceRowData extends Data
{
    public function __construct(
        public int $id,
        public BookingSourceBadgeData $badge,
        public string $typeLabel,
        public ?int $otaChannelId,
        public ?string $otaChannelName,
        public bool $isSystem,
        public bool $isActive,
        public int $usedCount,
        public int $openCount = 0,
        public ?string $logoOriginalUrl = null,
        /** On a real OTA channel, so the badge can be the channel's logo. */
        public bool $canUseChannelLogo = false,
        public bool $usesChannelLogo = false,
        public ?string $channelLogoUrl = null,
    ) {}

    /**
     * `usedCount` counts every booking that has the source; `openCount` the Confirmed and In house ones, which block Delete.
     */
    public static function fromModel(BookingSource $source, int $usedCount, int $openCount = 0): self
    {
        return new self(
            id: $source->id,
            badge: BookingSourceBadgeData::fromModel($source),
            typeLabel: $source->type->label(),
            otaChannelId: $source->ota_channel_id,
            otaChannelName: $source->otaChannel?->name,
            isSystem: $source->is_system,
            isActive: $source->is_active,
            usedCount: $usedCount,
            openCount: $openCount,
            logoOriginalUrl: $source->logoOriginalUrl(),
            canUseChannelLogo: $source->otaChannel !== null && ! $source->otaChannel->is_other,
            usesChannelLogo: $source->uses_channel_logo,
            channelLogoUrl: $source->otaChannel?->logoUrl(),
        );
    }
}
