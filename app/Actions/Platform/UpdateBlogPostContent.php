<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;

class UpdateBlogPostContent
{
    public function __construct(private BlogMarkdown $markdown, private RemoveUnusedBlogPostImages $removeUnusedImages) {}

    /**
     * Save the text of a post (the editor's Content tab), render its HTML again and delete the inline images the text
     * has stopped using (see RemoveUnusedBlogPostImages).
     */
    public function __invoke(User $admin, BlogPost $post, ?string $markdown): BlogPost
    {
        $markdown ??= '';
        $oldMarkdown = $post->body_markdown;

        $post->update([
            'body_markdown' => $markdown,
            'body_html' => $this->markdown->toHtml($markdown),
        ]);

        ($this->removeUnusedImages)($post, $oldMarkdown, $markdown);

        activity()
            ->performedOn($post)
            ->causedBy($admin)
            ->event('blog-post.content-updated')
            ->log('Blog post content updated');

        return $post;
    }
}
