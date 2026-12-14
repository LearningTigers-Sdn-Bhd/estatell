<?php

namespace App\Enums;

/**
 * Why a blog post cannot be published. PublishBlogPost returns it and writes nothing.
 */
enum BlogPostPublishRefusal: string
{
    case AlreadyPublished = 'already_published';
    case NoText = 'no_text';

    public function message(): string
    {
        return match ($this) {
            self::AlreadyPublished => __('This post is already published.'),
            self::NoText => __('Write the post before you publish it.'),
        };
    }
}
