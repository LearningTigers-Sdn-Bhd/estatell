<?php

namespace App\Services\Landing;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Support\Str;

/**
 * The URL part of a blog category (`/blog/category/{slug}`): lower case, words joined by dashes, unique across all
 * categories. It is locked once a published post uses the category, because its page is public then.
 */
class BlogCategorySlug
{
    /**
     * Make a slug from any text and add `-2`, `-3`, ... when another category already uses it.
     */
    public function uniqueFrom(string $text): string
    {
        $base = Str::limit(Str::slug($text), BlogCategory::SLUG_MAX_LENGTH - 4, '') ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (BlogCategory::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function isLocked(BlogCategory $category): bool
    {
        return BlogPost::query()->published()->where('blog_category_id', $category->id)->exists();
    }
}
