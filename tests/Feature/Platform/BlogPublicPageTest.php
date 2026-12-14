<?php

use App\Models\BlogPost;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogTableOfContents;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.url' => 'https://estatell.example']);
    $this->withoutVite();
});

test('the blog list shows only published posts, newest first', function () {
    $older = BlogPost::factory()->published()->create(['published_at' => now()->subDays(5)]);
    $newer = BlogPost::factory()->published()->create(['published_at' => now()->subDay()]);
    BlogPost::factory()->create();
    BlogPost::factory()->published()->create(['published_at' => now()->addDay()]);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertDontSee('noindex', false)
        ->assertInertia(fn (Assert $page) => $page->component('blog/index')
            ->has('posts', 2)
            ->where('posts.0.slug', $newer->slug)
            ->where('posts.0.publishedOn', $newer->published_at->format('Y-m-d'))
            ->where('posts.1.slug', $older->slug));
});

test('a published post shows its text, search fields and table of contents', function () {
    $markdown = "## Why it matters\n\nText.\n\n### A detail\n\nMore.";
    $post = BlogPost::factory()->published()->create([
        'body_markdown' => $markdown,
        'body_html' => app(BlogMarkdown::class)->toHtml($markdown),
        'seo_title' => null,
        'seo_description' => 'Search text',
    ]);

    $this->get(route('blog.show', $post->slug))
        ->assertOk()
        ->assertDontSee('noindex', false)
        ->assertInertia(fn (Assert $page) => $page->component('blog/show')
            ->where('post.slug', $post->slug)
            ->where('post.searchTitle', $post->title)
            ->where('post.searchDescription', 'Search text')
            ->where('post.coverUrl', null)
            ->where('post.headings', [
                ['id' => 'why-it-matters', 'text' => 'Why it matters', 'level' => 2],
                ['id' => 'a-detail', 'text' => 'A detail', 'level' => 3],
            ]));
});

test('a draft, a post published later and an unknown slug are 404s', function () {
    $draft = BlogPost::factory()->create();
    $later = BlogPost::factory()->published()->create(['published_at' => now()->addDay()]);

    $this->get(route('blog.show', $draft->slug))->assertNotFound();
    $this->get(route('blog.show', $later->slug))->assertNotFound();
    $this->get('/blog/does-not-exist')->assertNotFound();
});

test('the table of contents reads only h2 and h3 headings with an id', function () {
    $html = '<h2 id="one">One <code>x</code></h2><h3 id="two">Two</h3><h4 id="three">Three</h4><h2>No id</h2>';

    expect(app(BlogTableOfContents::class)->fromHtml($html))->sequence(
        fn ($heading) => $heading->id->toBe('one')->text->toBe('One x')->level->toBe(2),
        fn ($heading) => $heading->id->toBe('two')->level->toBe(3),
    )->and(app(BlogTableOfContents::class)->fromHtml(''))->toBe([]);
});

test('a scheduled post appears on the blog and in the sitemap once its time passes', function () {
    $post = BlogPost::factory()->published()->create(['published_at' => now()->addHour()]);

    $this->get(route('blog.show', $post->slug))->assertNotFound();
    $this->get('/sitemap.xml')->assertDontSee('/blog/'.$post->slug);

    $this->travel(1)->hour();

    $this->get(route('blog.show', $post->slug))->assertOk();
    $this->get('/sitemap.xml')->assertSee('/blog/'.$post->slug);
});
