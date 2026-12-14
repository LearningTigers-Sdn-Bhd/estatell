<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UnpublishBlogPost
{
    /**
     * Take a post off the public blog and back to draft. A post that was live keeps its publish time and slug. A
     * scheduled post was never live, so its time is cleared and its URL unlocks again. Returns false when the post is
     * already a draft.
     */
    public function __invoke(User $admin, BlogPost $post): bool
    {
        return DB::transaction(function () use ($admin, $post): bool {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->status->canTransitionTo(BlogPostStatus::Draft)) {
                return false;
            }

            $scheduled = $post->published_at?->isFuture() ?? false;

            $post->update(['status' => BlogPostStatus::Draft, 'published_at' => $scheduled ? null : $post->published_at]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event($scheduled ? 'blog-post.unscheduled' : 'blog-post.unpublished')
                ->log($scheduled ? 'Blog post schedule cancelled' : 'Blog post unpublished');

            return true;
        });
    }
}
