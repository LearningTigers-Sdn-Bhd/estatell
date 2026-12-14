<?php

namespace App\Services\Landing;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Turns a blog post's Markdown into the HTML the public page shows. GitHub-flavoured Markdown (tables, task lists,
 * strikethrough, autolinks). Raw HTML is stripped and javascript:, vbscript:, file: and data: links are dropped, so a pasted
 * post can never run a script. Headings get an id (`section-why-it-matters`) for the table of contents; the prefix keeps
 * them apart from the page's own ids, such as `top`. Links to other sites open in a new tab with noopener and noreferrer.
 */
class BlogMarkdown
{
    public function toHtml(string $markdown): string
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'heading_permalink' => [
                'apply_id_to_heading' => true,
                'id_prefix' => 'section',
                'fragment_prefix' => '',
                'insert' => 'none',
                'min_heading_level' => 2,
                'max_heading_level' => 3,
            ],
            'external_link' => [
                'internal_hosts' => [(string) parse_url((string) config('app.url'), PHP_URL_HOST)],
                'open_in_new_window' => true,
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new HeadingPermalinkExtension);
        $environment->addExtension(new ExternalLinkExtension);

        return (new MarkdownConverter($environment))->convert($markdown)->getContent();
    }
}
