<?php

namespace App\Services\Landing;

use App\Models\BlogPost;
use App\Models\BlogPostKeyword;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The published posts to read after a post: those that share the most keywords first (case ignored), then those in the
 * same category, then the newest. Never the post itself. See docs/01-platform/11-blog.md#keep-reading.
 */
class RelatedBlogPosts
{
    public const int LIMIT = 3;

    /**
     * Load `keywords` on the post first.
     *
     * @return Collection<int, BlogPost>
     */
    public function for(BlogPost $post): Collection
    {
        $keywords = $post->keywords->map(fn (BlogPostKeyword $keyword): string => mb_strtolower($keyword->keyword))->all();

        return BlogPost::query()->published()->whereKeyNot($post->id)
            ->with(['media', 'category'])
            ->withCount(['keywords as shared_keywords_count' => function (Builder $query) use ($keywords): void {
                $query->whereIn($query->raw('lower(keyword)'), $keywords);
            }])
            ->orderByDesc('shared_keywords_count')
            ->when($post->blog_category_id, fn (Builder $query, int $categoryId) => $query
                ->orderByRaw('case when blog_category_id = ? then 0 else 1 end', [$categoryId]))
            ->latest('published_at')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();
    }
}
