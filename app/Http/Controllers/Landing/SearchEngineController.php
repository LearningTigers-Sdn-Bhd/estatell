<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Services\Landing\ServicePages;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * What crawlers read first: robots.txt, the sitemap and llms.txt for AI tools. All three are built from APP_URL,
 * ServicePages and the published blog posts, so a new service, a new post or a new domain needs no edits here.
 */
class SearchEngineController extends Controller
{
    private const CACHE = 'public, max-age=3600';

    /**
     * Only production is open to crawlers. The demo and any staging copy must never be indexed. The assets stay open too:
     * Google renders a page with its styles, scripts and images, and reads the icon for the search result.
     * Of the public media disk only blog images are open (`/storage/blog/`); booking site photos stay out of image search.
     */
    public function robots(): Response
    {
        $lines = app()->isProduction()
            ? [
                'User-agent: *',
                'Allow: /$',
                'Allow: /services/',
                'Allow: /blog',
                'Allow: /terms-and-conditions',
                'Allow: /privacy-policy',
                'Allow: /contact',
                'Allow: /sitemap.xml',
                'Allow: /llms.txt',
                'Allow: /build/',
                'Allow: /images/',
                'Allow: /storage/blog/',
                'Allow: /favicon.ico',
                'Allow: /icon.png',
                'Allow: /apple-touch-icon.png',
                'Disallow: /',
                '',
                'Sitemap: '.ServicePages::url(route('sitemap', absolute: false)),
            ]
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", headers: ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => self::CACHE]);
    }

    public function sitemap(): Response
    {
        $paths = [
            route('home', absolute: false),
            ...array_map(fn (string $slug): string => $this->servicePath($slug), ServicePages::slugs()),
            route('blog.index', absolute: false),
            route('terms', absolute: false),
            route('privacy', absolute: false),
            route('contact', absolute: false),
        ];

        $urls = implode('', array_map(fn (string $path): string => '<url><loc>'.e(ServicePages::url($path)).'</loc></url>', $paths));
        $urls .= $this->publishedPosts()->map(fn (BlogPost $post): string => '<url><loc>'.e(ServicePages::url($this->postPath($post))).'</loc>'
            .'<lastmod>'.$post->updated_at?->toAtomString().'</lastmod></url>')->implode('');

        return response(
            '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>',
            headers: ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => self::CACHE],
        );
    }

    public function llms(): Response
    {
        $services = array_map(
            fn (array $service): string => "- [{$service['name']}](".ServicePages::url($this->servicePath($service['slug']))."): {$service['description']}",
            ServicePages::all(),
        );

        $posts = $this->publishedPosts()->map(
            fn (BlogPost $post): string => "- [{$post->title}](".ServicePages::url($this->postPath($post))."): {$post->excerpt}",
        )->all();

        $lines = [
            '# Estatell',
            '',
            '> PMS, Channel Manager and Booking Engine in one system. AI, automation and self-service layered on top to run your hotel end to end. Built for independent and boutique hotels.',
            '',
            '## Services',
            '',
            ...$services,
            '',
            ...($posts === [] ? [] : ['## Blog', '', ...$posts, '']),
            '## Company',
            '',
            '- [Home]('.ServicePages::url('/').'): What Estatell is and how the services fit together.',
            '- Contact: hello@estatell.com',
        ];

        return response(
            implode("\n", $lines)."\n",
            headers: ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => self::CACHE],
        );
    }

    /**
     * @return Collection<int, BlogPost>
     */
    private function publishedPosts(): Collection
    {
        return BlogPost::query()->published()->latest('published_at')->get(['id', 'title', 'slug', 'excerpt', 'published_at', 'updated_at']);
    }

    private function postPath(BlogPost $post): string
    {
        return route('blog.show', $post->slug, absolute: false);
    }

    private function servicePath(string $slug): string
    {
        return route('services.show', $slug, absolute: false);
    }
}
