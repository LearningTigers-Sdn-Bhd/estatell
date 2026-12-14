<?php

namespace App\Services\Landing;

use App\Models\BlogPost;
use Illuminate\Support\Str;

/**
 * The URL part of a blog post (`/blog/{slug}`): lower case, words joined by dashes, unique across all posts.
 */
class BlogPostSlug
{
    public const int MAX_LENGTH = 160;

    /** Words no post may use, because `/blog/{word}` is taken by another blog page. */
    public const array RESERVED = ['category'];

    /**
     * Make a slug from any text and add `-2`, `-3`, ... when another post already uses it.
     */
    public function uniqueFrom(string $text, ?int $ignorePostId = null): string
    {
        $base = Str::limit(Str::slug($text), self::MAX_LENGTH - 4, '') ?: 'post';
        $slug = $base;
        $suffix = 2;

        while ($this->taken($slug, $ignorePostId)) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    private function taken(string $slug, ?int $ignorePostId): bool
    {
        return in_array($slug, self::RESERVED, true) || BlogPost::query()
            ->where('slug', $slug)
            ->when($ignorePostId !== null, fn ($query) => $query->whereKeyNot($ignorePostId))
            ->exists();
    }
}
