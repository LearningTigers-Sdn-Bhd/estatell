<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Models\BlogPost;
use Spatie\LaravelData\Data;

/**
 * One row of the admin blog list.
 */
class AdminBlogPostRowData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public BadgeData $status,
        public ?string $publishedAt,
        public string $updatedAt,
    ) {}

    public static function fromModel(BlogPost $post): self
    {
        return new self(
            id: $post->id,
            title: $post->title,
            slug: $post->slug,
            status: BadgeData::fromBlogPostStatus($post->status),
            publishedAt: $post->published_at?->format('Y-m-d'),
            updatedAt: $post->updated_at?->format('Y-m-d H:i') ?? '',
        );
    }
}
