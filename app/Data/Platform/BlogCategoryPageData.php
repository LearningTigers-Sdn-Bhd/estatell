<?php

namespace App\Data\Platform;

use App\Models\BlogCategory;
use Spatie\LaravelData\Data;

/**
 * The category of a public category page. `description` is the heading's text and the meta description; without one it
 * falls back to a sentence with the name.
 */
class BlogCategoryPageData extends Data
{
    public function __construct(
        public string $name,
        public string $slug,
        public string $description,
    ) {}

    public static function fromModel(BlogCategory $category): self
    {
        return new self(
            name: $category->name,
            slug: $category->slug,
            description: $category->description ?: __('Posts about :name from the Estatell Team.', ['name' => $category->name]),
        );
    }
}
