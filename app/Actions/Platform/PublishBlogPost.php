<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostPublishRefusal;
use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PublishBlogPost
{
    /**
     * Put a post on the public blog now, or schedule it for a later time when `$publishAt` is given. A scheduled post is
     * `published` with a future publish time, so the public pages show it once that time passes. Publishing a scheduled
     * post now replaces its time. A post that was live keeps its first publish time and cannot be scheduled. Returns why
     * it refused, or null when the post is published or scheduled.
     */
    public function __invoke(User $admin, BlogPost $post, ?CarbonImmutable $publishAt = null): ?BlogPostPublishRefusal
    {
        return DB::transaction(function () use ($admin, $post, $publishAt): ?BlogPostPublishRefusal {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            $wasLive = $post->published_at !== null && $post->published_at->lte(now());

            if ($post->status === BlogPostStatus::Published && $wasLive) {
                return BlogPostPublishRefusal::AlreadyPublished;
            }

            if (trim($post->body_markdown) === '') {
                return BlogPostPublishRefusal::NoText;
            }

            if ($publishAt !== null) {
                if ($wasLive) {
                    return BlogPostPublishRefusal::WasLive;
                }

                if ($publishAt->lt(now()->addMinutes(BlogPost::SCHEDULE_LEAD_MINUTES))) {
                    return BlogPostPublishRefusal::TooSoon;
                }

                $post->update(['status' => BlogPostStatus::Published, 'published_at' => $publishAt]);

                activity()
                    ->performedOn($post)
                    ->causedBy($admin)
                    ->event('blog-post.scheduled')
                    ->withProperties(['publish_at' => $publishAt->toIso8601String()])
                    ->log('Blog post scheduled');

                return null;
            }

            $post->update(['status' => BlogPostStatus::Published, 'published_at' => $wasLive ? $post->published_at : now()]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.published')
                ->log('Blog post published');

            return null;
        });
    }
}
