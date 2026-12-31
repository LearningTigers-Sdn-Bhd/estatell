<?php

namespace App\Models;

use App\Enums\BookingSourceIcon;
use App\Enums\BookingSourceType;
use App\Enums\SwatchColor;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Where a property's bookings come from, in the property's own words (Phone, WhatsApp, Booking.com). The type carries
 * the rules. `is_system` rows (Company / Travel agent, Walk-in, Booking Engine) cannot be renamed or turned off. The badge
 * is the OTA channel's logo (`uses_channel_logo`), the property's own logo, or else an icon or one or two letters on a swatch color. See docs/12-reservations/11-booking-sources.md.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property BookingSourceType $type
 * @property string $ota_commission_percent
 * @property int|null $ota_channel_id
 * @property bool $uses_channel_logo
 * @property bool $hides_card_prices
 * @property bool $is_system
 * @property bool $is_active
 * @property int $sort_order
 * @property BookingSourceIcon|null $badge_icon
 * @property string|null $badge_letters
 * @property SwatchColor $badge_color
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable([
    'name', 'type', 'ota_commission_percent', 'ota_channel_id', 'uses_channel_logo', 'hides_card_prices', 'is_active', 'sort_order', 'badge_icon', 'badge_letters', 'badge_color',
])]
class BookingSource extends Model implements HasMedia
{
    /** @use HasFactory<BookingSourceFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    public const string LOGO = 'booking_source_logo';

    /** The same types as the property logo, because both use the same image input. */
    public const array LOGO_MIME_TYPES = Property::LOGO_MIME_TYPES;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => BookingSourceType::class,
            'ota_commission_percent' => 'decimal:2',
            'uses_channel_logo' => 'boolean',
            'hides_card_prices' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'badge_icon' => BookingSourceIcon::class,
            'badge_color' => SwatchColor::class,
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<OtaChannel, $this>
     */
    public function otaChannel(): BelongsTo
    {
        return $this->belongsTo(OtaChannel::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::LOGO)
            ->singleFile()
            ->acceptsMimeTypes(self::LOGO_MIME_TYPES)
            ->useDisk(config('filesystems.public_media'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->performOnCollections(self::LOGO)->nonQueued()->fit(Fit::Crop, 128, 128)->format('webp');
    }

    /**
     * The small square logo for the badge, or null: the OTA channel's logo when the source uses it, or else the
     * property's own. Eager load `media` and `otaChannel.media` for a list.
     */
    public function logoUrl(): ?string
    {
        if ($this->uses_channel_logo) {
            return $this->otaChannel?->logoUrl();
        }

        return $this->getFirstMediaUrl(self::LOGO, 'thumb') ?: null;
    }

    /** The property's own saved logo file, for cropping it again, or null. */
    public function logoOriginalUrl(): ?string
    {
        return $this->getFirstMediaUrl(self::LOGO) ?: null;
    }

    /**
     * @param  Builder<BookingSource>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Staff rows first, in their order; system rows at the end.
     *
     * @param  Builder<BookingSource>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('is_system')->orderBy('sort_order')->orderBy('id');
    }
}
