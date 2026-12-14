<?php

namespace App\Enums;

/**
 * Why a blog post cannot be published. PublishBlogPost returns it and writes nothing.
 */
enum BlogPostPublishRefusal: string
{
    case AlreadyPublished = 'already_published';
    case NoText = 'no_text';
    case TooSoon = 'too_soon';
    case WasLive = 'was_live';

    public function message(): string
    {
        return match ($this) {
            self::AlreadyPublished => __('This post is already published.'),
            self::NoText => __('Write the post before you publish it.'),
            self::TooSoon => __('Pick a time at least 5 minutes from now.'),
            self::WasLive => __('This post was live before, so it keeps its first date. Publish it now instead.'),
        };
    }
}
