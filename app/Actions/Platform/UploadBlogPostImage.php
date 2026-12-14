<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class UploadBlogPostImage
{
    /**
     * Store an image for the post body and return its URL for the Markdown. The image stays with the post until the
     * post is deleted, even when the text no longer uses it.
     */
    public function __invoke(User $admin, BlogPost $post, UploadedFile $file): string
    {
        $media = $post->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$file->guessExtension())
            ->toMediaCollection(BlogPost::IMAGES);

        activity()
            ->performedOn($post)
            ->causedBy($admin)
            ->event('blog-post.image-uploaded')
            ->log('Blog post image uploaded');

        return $media->getUrl('inline');
    }
}
