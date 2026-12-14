<?php

namespace App\Data\Platform;

use App\Models\BlogCategory;
use Spatie\LaravelData\Data;

/**
 * A blog category as a link to `/blog/category/{slug}`: a pill on the blog list, the label on a card and above a post.
 */
class BlogCategoryLinkData extends Data
{
    public function __construct(
        public string $name,
        public string $slug,
    ) {}

    public static function fromModel(BlogCategory $category): self
    {
        return new self(name: $category->name, slug: $category->slug);
    }
}
