<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\OtaChannelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * An online travel agency (OTA) that owners can hand over logins for. Platform admins manage the list. The
 * Other row is locked: it cannot be renamed or deactivated, and has no logo.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $channex_code
 * @property int $sort_order
 * @property bool $is_active
 * @property bool $is_other
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['code', 'name', 'channex_code', 'sort_order', 'is_active', 'is_other'])]
class OtaChannel extends Model implements HasMedia
{
    /** @use HasFactory<OtaChannelFactory> */
    use HasFactory, InteractsWithMedia;

    public const string LOGO = 'ota_channel_logo';

    /** The same types as the property logo, because both use the same image input. */
    public const array LOGO_MIME_TYPES = Property::LOGO_MIME_TYPES;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_other' => 'boolean',
        ];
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

    /** The small square logo for a badge, or null. Eager load `media` for a list. */
    public function logoUrl(): ?string
    {
        return $this->getFirstMediaUrl(self::LOGO, 'thumb') ?: null;
    }

    /** The saved logo file, for cropping it again, or null. */
    public function logoOriginalUrl(): ?string
    {
        return $this->getFirstMediaUrl(self::LOGO) ?: null;
    }

    /**
     * Only the channels that owners can pick.
     *
     * @param  Builder<OtaChannel>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The admin list order: sort order first, then id.
     *
     * @param  Builder<OtaChannel>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
