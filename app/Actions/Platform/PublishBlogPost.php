<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PublishBlogPost
{
    /**
     * Put a draft on the public blog. The first publish sets the publish time; publishing again later keeps it. Returns
     * false when the post is already published.
     */
    public function __invoke(User $admin, BlogPost $post): bool
    {
        return DB::transaction(function () use ($admin, $post): bool {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->status->canTransitionTo(BlogPostStatus::Published)) {
                return false;
            }

            $post->update(['status' => BlogPostStatus::Published, 'published_at' => $post->published_at ?? now()]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.published')
                ->log('Blog post published');

            return true;
        });
    }
}
