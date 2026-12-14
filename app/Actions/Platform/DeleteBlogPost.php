<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteBlogPost
{
    /**
     * Delete a post for good, with its cover and inline images. Nothing else points at a post.
     */
    public function __invoke(User $admin, BlogPost $post): void
    {
        DB::transaction(function () use ($admin, $post): void {
            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.deleted')
                ->withProperties(['slug' => $post->slug])
                ->log('Blog post deleted');

            $post->delete();
        });
    }
}
