<?php

namespace App\Services\Landing;

use App\Models\BlogPostKeyword;

/**
 * Keywords to offer in the blog editor: those already used on any post, then those of the service pages, so posts and
 * pages reuse the same search terms. Each appears once (case ignored), in alphabetical order.
 */
class BlogKeywordSuggestions
{
    /**
     * @return list<string>
     */
    public function all(): array
    {
        $serviceKeywords = collect(ServicePages::all())->pluck('keywords')->flatten();

        return array_values(BlogPostKeyword::query()->distinct()->pluck('keyword')
            ->concat($serviceKeywords)
            ->filter(fn (mixed $keyword): bool => is_string($keyword) && $keyword !== '')
            ->unique(fn (string $keyword): string => mb_strtolower($keyword))
            ->sort(fn (string $a, string $b): int => strcasecmp($a, $b))
            ->all());
    }
}
