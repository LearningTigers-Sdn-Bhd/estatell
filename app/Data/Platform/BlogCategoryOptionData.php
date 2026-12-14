<?php

namespace App\Data\Platform;

use App\Models\BlogCategory;
use Spatie\LaravelData\Data;

/**
 * One choice in the Category picker on the blog editor's Details tab.
 */
class BlogCategoryOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}

    public static function fromModel(BlogCategory $category): self
    {
        return new self(id: $category->id, name: $category->name);
    }
}
