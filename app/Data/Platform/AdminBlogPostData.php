<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\BlogPostKeyword;
use Spatie\LaravelData\Data;

/**
 * A blog post on the admin edit page. Times are in Malaysia time. `slugLocked` is true once the post has a publish time,
 * live or scheduled. `published` is true while the public can read the post. `publishedAt` (`Y-m-d H:i`) is set once the
 * post was live; `scheduledFor` only while its time is still ahead. `wasLive` posts keep their first date, so they cannot
 * be scheduled. `keywords` are in the admin's order; load them first. `updatedAt` changes on each save, so the page can start the form again from the saved copy.
 */
class AdminBlogPostData extends Data
{
    /**
     * @param  list<string>  $keywords
     */
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public bool $slugLocked,
        public string $excerpt,
        public ?int $blogCategoryId,
        public string $bodyMarkdown,
        public string $bodyHtml,
        public ?string $seoTitle,
        public ?string $seoDescription,
        public array $keywords,
        public BadgeData $status,
        public bool $published,
        public bool $wasLive,
        public ?string $publishedAt,
        public ?string $scheduledFor,
        public ?string $coverUrl,
        public ?string $coverOriginalUrl,
        public string $updatedAt,
    ) {}

    public static function fromModel(BlogPost $post): self
    {
        $cover = $post->getFirstMedia(BlogPost::COVER);
        $wasLive = $post->published_at !== null && $post->published_at->lte(now());
        $scheduled = $post->status === BlogPostStatus::Published && ! $wasLive;
        $publishedAt = $post->published_at?->setTimezone(BlogPost::TIME_ZONE)->format('Y-m-d H:i');

        return new self(
            id: $post->id,
            title: $post->title,
            slug: $post->slug,
            slugLocked: $post->published_at !== null,
            excerpt: $post->excerpt,
            blogCategoryId: $post->blog_category_id,
            bodyMarkdown: $post->body_markdown,
            bodyHtml: $post->body_html,
            seoTitle: $post->seo_title,
            seoDescription: $post->seo_description,
            keywords: array_values($post->keywords->map(fn (BlogPostKeyword $keyword): string => $keyword->keyword)->all()),
            status: $scheduled ? BadgeData::forScheduledBlogPost() : BadgeData::fromBlogPostStatus($post->status),
            published: $post->status === BlogPostStatus::Published && $wasLive,
            wasLive: $wasLive,
            publishedAt: $wasLive ? $publishedAt : null,
            scheduledFor: $scheduled ? $publishedAt : null,
            coverUrl: $cover?->getUrl('thumb'),
            coverOriginalUrl: $cover?->getUrl(),
            updatedAt: $post->updated_at?->format('Y-m-d H:i:s') ?? '',
        );
    }
}
