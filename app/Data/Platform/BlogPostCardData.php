<?php

namespace App\Data\Platform;

use App\Models\BlogPost;
use Spatie\LaravelData\Data;

/**
 * One post on the public blog list. `publishedOn` is `Y-m-d` in Malaysia time. Load `category` first.
 */
class BlogPostCardData extends Data
{
    public function __construct(
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $publishedOn,
        public ?string $coverUrl,
        public ?BlogCategoryLinkData $category,
    ) {}

    public static function fromModel(BlogPost $post): self
    {
        return new self(
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            publishedOn: $post->published_at?->setTimezone(BlogPost::TIME_ZONE)->format('Y-m-d') ?? '',
            coverUrl: self::coverUrl($post),
            category: $post->category === null ? null : BlogCategoryLinkData::fromModel($post->category),
        );
    }

    /**
     * The 1600 px `web` copy of the cover, or the original while the queued copy is not made yet.
     */
    public static function coverUrl(BlogPost $post): ?string
    {
        $cover = $post->getFirstMedia(BlogPost::COVER);

        if ($cover === null) {
            return null;
        }

        return $cover->hasGeneratedConversion('web') ? $cover->getUrl('web') : $cover->getUrl();
    }
}
