<?php

namespace App\Data\Platform;

use App\Models\BlogPost;
use App\Models\BlogPostKeyword;
use App\Services\Landing\BlogTableOfContents;
use Spatie\LaravelData\Data;

/**
 * One public blog post. Empty search fields fall back to the title and the excerpt. `publishedAt` and `updatedAt` are
 * ISO 8601 for the BlogPosting data; `publishedOn` is `Y-m-d` for the byline. Load `category` and `keywords` first.
 */
class BlogPostPageData extends Data
{
    /**
     * @param  list<string>  $keywords
     * @param  list<BlogHeadingData>  $headings
     */
    public function __construct(
        public string $title,
        public string $slug,
        public string $excerpt,
        public string $bodyHtml,
        public string $searchTitle,
        public string $searchDescription,
        public array $keywords,
        public string $publishedOn,
        public string $publishedAt,
        public string $updatedAt,
        public ?string $coverUrl,
        public array $headings,
        public ?BlogCategoryLinkData $category,
    ) {}

    public static function fromModel(BlogPost $post, BlogTableOfContents $contents): self
    {
        return new self(
            title: $post->title,
            slug: $post->slug,
            excerpt: $post->excerpt,
            bodyHtml: $post->body_html,
            searchTitle: $post->seo_title ?: $post->title,
            searchDescription: $post->seo_description ?: $post->excerpt,
            keywords: array_values($post->keywords->map(fn (BlogPostKeyword $keyword): string => $keyword->keyword)->all()),
            publishedOn: $post->published_at?->setTimezone(BlogPost::TIME_ZONE)->format('Y-m-d') ?? '',
            publishedAt: $post->published_at?->toAtomString() ?? '',
            updatedAt: $post->updated_at?->toAtomString() ?? '',
            coverUrl: BlogPostCardData::coverUrl($post),
            headings: $contents->fromHtml($post->body_html),
            category: $post->category === null ? null : BlogCategoryLinkData::fromModel($post->category),
        );
    }
}
