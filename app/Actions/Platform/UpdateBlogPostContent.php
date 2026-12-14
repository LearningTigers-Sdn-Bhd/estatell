<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;

class UpdateBlogPostContent
{
    public function __construct(private BlogMarkdown $markdown) {}

    /**
     * Save the text of a post (the editor's Content tab) and render its HTML again.
     */
    public function __invoke(User $admin, BlogPost $post, ?string $markdown): BlogPost
    {
        $markdown ??= '';

        $post->update([
            'body_markdown' => $markdown,
            'body_html' => $this->markdown->toHtml($markdown),
        ]);

        activity()
            ->performedOn($post)
            ->causedBy($admin)
            ->event('blog-post.content-updated')
            ->log('Blog post content updated');

        return $post;
    }
}
