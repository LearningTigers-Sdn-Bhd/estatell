<?php

namespace App\Data\Platform;

use App\Models\BlogCategory;
use Spatie\LaravelData\Data;

/**
 * One row of Blog › Categories. Needs `posts_count` and `published_posts_count` loaded. `slugLocked` is true while a
 * published post uses the category, because its page is public then.
 */
class AdminBlogCategoryData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public ?string $description,
        public int $postsCount,
        public bool $slugLocked,
    ) {}

    public static function fromModel(BlogCategory $category): self
    {
        return new self(
            id: $category->id,
            name: $category->name,
            slug: $category->slug,
            description: $category->description,
            postsCount: (int) $category->getAttribute('posts_count'),
            slugLocked: (int) $category->getAttribute('published_posts_count') > 0,
        );
    }
}
