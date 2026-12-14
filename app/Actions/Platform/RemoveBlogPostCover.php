<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;

class RemoveBlogPostCover
{
    /**
     * Remove the cover image. Returns false when the post has none.
     */
    public function __invoke(User $admin, BlogPost $post): bool
    {
        if (! $post->hasMedia(BlogPost::COVER)) {
            return false;
        }

        $post->clearMediaCollection(BlogPost::COVER);

        activity()
            ->performedOn($post)
            ->causedBy($admin)
            ->event('blog-post.cover-removed')
            ->log('Blog post cover removed');

        return true;
    }
}
