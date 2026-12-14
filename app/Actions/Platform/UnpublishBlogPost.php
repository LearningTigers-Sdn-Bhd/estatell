<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UnpublishBlogPost
{
    /**
     * Take a post off the public blog and back to draft. It keeps its publish time and slug. Returns false when the post
     * is already a draft.
     */
    public function __invoke(User $admin, BlogPost $post): bool
    {
        return DB::transaction(function () use ($admin, $post): bool {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->status->canTransitionTo(BlogPostStatus::Draft)) {
                return false;
            }

            $post->update(['status' => BlogPostStatus::Draft]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.unpublished')
                ->log('Blog post unpublished');

            return true;
        });
    }
}
