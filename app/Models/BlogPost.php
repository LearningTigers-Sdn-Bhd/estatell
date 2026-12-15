<?php

namespace App\Models;

use App\Enums\BlogPostStatus;
use Carbon\CarbonImmutable;
use Database\Factories\BlogPostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * A post on the public blog, written by platform admins. The Markdown is the source; `body_html` is rendered from it on
 * every save and is what the public page shows.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $excerpt
 * @property string $body_markdown
 * @property string $body_html
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property BlogPostStatus $status
 * @property CarbonImmutable|null $published_at
 * @property int|null $blog_category_id
 * @property-read BlogCategory|null $category
 * @property-read Collection<int, BlogPostKeyword> $keywords
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['title', 'slug', 'excerpt', 'blog_category_id', 'body_markdown', 'body_html', 'seo_title', 'seo_description', 'status', 'published_at'])]
class BlogPost extends Model implements HasMedia
{
    /** @use HasFactory<BlogPostFactory> */
    use HasFactory, InteractsWithMedia;

    /** The one cover image, shown on the list, at the top of the post and as the share image. */
    public const string COVER = 'cover';

    /** Images placed inside the post body. */
    public const string IMAGES = 'images';

    public const int IMAGE_MAX_KB = 5120;

    /** Admins pick and read publish times in Malaysia time; the database keeps UTC. */
    public const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /** A scheduled time must be at least this far ahead. */
    public const int SCHEDULE_LEAD_MINUTES = 5;

    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public const array IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /** The most search keywords a post can have, and the longest one. */
    public const int KEYWORDS_MAX = 10;

    public const int KEYWORD_MAX_LENGTH = 60;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BlogPostStatus::class,
            'published_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<BlogCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    /**
     * The search keywords, in the order the admin put them.
     *
     * @return HasMany<BlogPostKeyword, $this>
     */
    public function keywords(): HasMany
    {
        return $this->hasMany(BlogPostKeyword::class)->orderBy('position');
    }

    /**
     * Posts the public may read: published, with a publish time that has passed.
     *
     * @param  Builder<BlogPost>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', BlogPostStatus::Published)->where('published_at', '<=', now());
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER)
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES)
            ->useDisk(config('filesystems.public_media'));

        $this->addMediaCollection(self::IMAGES)
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES)
            ->useDisk(config('filesystems.public_media'));
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->performOnCollections(self::COVER)->nonQueued()->width(400);
        $this->addMediaConversion('web')->performOnCollections(self::COVER)->width(1600);
        // Inline images: the editor puts this URL in the Markdown right after the upload, so it must exist at once.
        $this->addMediaConversion('inline')->performOnCollections(self::IMAGES)->nonQueued()->width(1600);
    }
}
