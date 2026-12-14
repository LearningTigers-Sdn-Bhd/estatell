<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RemoveBlogPostCover
{
    /**
     * Remove the cover image. Returns false when the post has none. The log is written first and the file deleted last,
     * because a deleted file cannot roll back.
     */
    public function __invoke(User $admin, BlogPost $post): bool
    {
        return DB::transaction(function () use ($admin, $post): bool {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            if (! $post->hasMedia(BlogPost::COVER)) {
                return false;
            }

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.cover-removed')
                ->log('Blog post cover removed');

            $post->clearMediaCollection(BlogPost::COVER);

            return true;
        });
    }
}
