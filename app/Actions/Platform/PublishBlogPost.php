<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostPublishRefusal;
use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PublishBlogPost
{
    /**
     * Put a draft on the public blog. The first publish sets the publish time; publishing again later keeps it. Returns
     * why it refused, or null when the post is now published.
     */
    public function __invoke(User $admin, BlogPost $post): ?BlogPostPublishRefusal
    {
        return DB::transaction(function () use ($admin, $post): ?BlogPostPublishRefusal {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->status->canTransitionTo(BlogPostStatus::Published)) {
                return BlogPostPublishRefusal::AlreadyPublished;
            }

            if (trim($post->body_markdown) === '') {
                return BlogPostPublishRefusal::NoText;
            }

            $post->update(['status' => BlogPostStatus::Published, 'published_at' => $post->published_at ?? now()]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.published')
                ->log('Blog post published');

            return null;
        });
    }
}
