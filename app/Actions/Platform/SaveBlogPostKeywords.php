<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;

class SaveBlogPostKeywords
{
    /**
     * Replace a post's keywords with this list, in its order. Each keyword is trimmed; blanks and repeats (case ignored)
     * are dropped, so the first spelling wins. A change touches the post, so its `updated_at` (the sitemap's lastmod)
     * moves too. The same list writes nothing. Call it inside the transaction that saves the post.
     *
     * @param  list<string>  $keywords
     */
    public function __invoke(BlogPost $post, array $keywords): void
    {
        $unique = collect($keywords)
            ->map(fn (string $keyword): string => trim($keyword))
            ->filter(fn (string $keyword): bool => $keyword !== '')
            ->unique(fn (string $keyword): string => mb_strtolower($keyword))
            ->values();

        if ($post->keywords()->pluck('keyword')->all() === $unique->all()) {
            return;
        }

        $post->keywords()->delete();
        $post->keywords()->createMany($unique->map(fn (string $keyword, int $index): array => [
            'keyword' => $keyword,
            'position' => $index + 1,
        ])->all());
        $post->touch();
    }
}
