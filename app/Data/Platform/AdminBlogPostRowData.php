<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use Spatie\LaravelData\Data;

/**
 * One row of the admin blog list. Times are in Malaysia time. `live` is true while the public can read the post.
 * `publishedAt` (`Y-m-d`) is set once the post was live; `scheduledFor` (`Y-m-d H:i`) only while its time is still
 * ahead. `wasLive` posts keep their first date, so they cannot be scheduled. Load `category` first.
 */
class AdminBlogPostRowData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public ?string $category,
        public BadgeData $status,
        public bool $live,
        public bool $wasLive,
        public ?string $publishedAt,
        public ?string $scheduledFor,
        public string $updatedAt,
    ) {}

    public static function fromModel(BlogPost $post): self
    {
        $wasLive = $post->published_at !== null && $post->published_at->lte(now());
        $scheduled = $post->status === BlogPostStatus::Published && ! $wasLive;
        $publishedAt = $post->published_at?->setTimezone(BlogPost::TIME_ZONE);

        return new self(
            id: $post->id,
            title: $post->title,
            slug: $post->slug,
            category: $post->category?->name,
            status: $scheduled ? BadgeData::forScheduledBlogPost() : BadgeData::fromBlogPostStatus($post->status),
            live: $post->status === BlogPostStatus::Published && $wasLive,
            wasLive: $wasLive,
            publishedAt: $wasLive ? $publishedAt?->format('Y-m-d') : null,
            scheduledFor: $scheduled ? $publishedAt?->format('Y-m-d H:i') : null,
            updatedAt: $post->updated_at?->setTimezone(BlogPost::TIME_ZONE)->format('Y-m-d H:i') ?? '',
        );
    }
}
