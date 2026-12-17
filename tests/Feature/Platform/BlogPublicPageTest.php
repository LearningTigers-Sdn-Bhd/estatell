<?php

use App\Models\BlogCategory;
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
                ['id' => 'section-why-it-matters', 'text' => 'Why it matters', 'level' => 2],
                ['id' => 'section-a-detail', 'text' => 'A detail', 'level' => 3],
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

test('a category page lists only its published posts, with its heading and pills', function () {
    $pricing = BlogCategory::factory()->create(['name' => 'Pricing', 'slug' => 'pricing', 'description' => null]);
    $frontDesk = BlogCategory::factory()->create(['name' => 'Front desk', 'slug' => 'front-desk']);
    $empty = BlogCategory::factory()->create(['name' => 'Channels', 'slug' => 'channels']);
    $inPricing = BlogPost::factory()->published()->for($pricing, 'category')->create();
    BlogPost::factory()->for($pricing, 'category')->create();
    BlogPost::factory()->published()->for($frontDesk, 'category')->create();
    BlogPost::factory()->for($empty, 'category')->create();

    $this->get(route('blog.category', 'pricing'))
        ->assertOk()
        ->assertDontSee('noindex', false)
        ->assertInertia(fn (Assert $page) => $page->component('blog/category')
            ->where('category.name', 'Pricing')
            ->where('category.description', 'Posts about Pricing from the Estatell Team.')
            ->has('posts', 1)
            ->where('posts.0.slug', $inPricing->slug)
            ->where('posts.0.category', ['name' => 'Pricing', 'slug' => 'pricing'])
            ->where('categories', [['name' => 'Front desk', 'slug' => 'front-desk'], ['name' => 'Pricing', 'slug' => 'pricing']]));
});

test('a category with no published post and an unknown category are 404s', function () {
    $scheduled = BlogCategory::factory()->create(['slug' => 'soon']);
    BlogPost::factory()->published()->for($scheduled, 'category')->create(['published_at' => now()->addDay()]);
    BlogCategory::factory()->create(['slug' => 'empty']);

    $this->get(route('blog.category', 'soon'))->assertNotFound();
    $this->get(route('blog.category', 'empty'))->assertNotFound();
    $this->get('/blog/category/does-not-exist')->assertNotFound();
});

test('the blog list has no pills while no category has a published post', function () {
    BlogPost::factory()->published()->create();
    BlogPost::factory()->for(BlogCategory::factory(), 'category')->create();

    $this->get(route('blog.index'))
        ->assertInertia(fn (Assert $page) => $page->component('blog/index')->where('categories', [])->where('posts.0.category', null));
});

test('a post carries its category for the label and the BlogPosting section', function () {
    $post = BlogPost::factory()->published()->for(BlogCategory::factory()->state(['name' => 'Pricing', 'slug' => 'pricing']), 'category')->create();

    $this->get(route('blog.show', $post->slug))
        ->assertInertia(fn (Assert $page) => $page->where('post.category', ['name' => 'Pricing', 'slug' => 'pricing']));
});

test('a post recommends shared keywords first, then its category, then the newest', function () {
    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->published()->for($category, 'category')->create();
    $post->keywords()->createMany([['keyword' => 'Smart lock', 'position' => 1], ['keyword' => 'door PIN', 'position' => 2]]);
    $oneShared = BlogPost::factory()->published()->create(['published_at' => now()->subDays(20)]);
    $oneShared->keywords()->create(['keyword' => 'smart LOCK', 'position' => 1]);
    $twoShared = BlogPost::factory()->published()->create(['published_at' => now()->subDays(30)]);
    $twoShared->keywords()->createMany([['keyword' => 'door PIN', 'position' => 1], ['keyword' => 'smart lock', 'position' => 2]]);
    $sameCategory = BlogPost::factory()->published()->for($category, 'category')->create(['published_at' => now()->subDays(10)]);
    BlogPost::factory()->published()->create(['published_at' => now()->subDay()]);

    $this->get(route('blog.show', $post->slug))
        ->assertInertia(fn (Assert $page) => $page->has('related', 3)
            ->where('related.0.slug', $twoShared->slug)
            ->where('related.1.slug', $oneShared->slug)
            ->where('related.2.slug', $sameCategory->slug));
});

test('a post with no keywords or category recommends the newest published posts', function () {
    $post = BlogPost::factory()->published()->create();
    $older = BlogPost::factory()->published()->create(['published_at' => now()->subDays(5)]);
    $newer = BlogPost::factory()->published()->create(['published_at' => now()->subDays(2)]);

    $this->get(route('blog.show', $post->slug))
        ->assertInertia(fn (Assert $page) => $page->has('related', 2)
            ->where('related.0.slug', $newer->slug)
            ->where('related.1.slug', $older->slug));
});

test('a post never recommends itself, a draft or a scheduled post', function () {
    $post = BlogPost::factory()->published()->create();
    BlogPost::factory()->create();
    BlogPost::factory()->published()->create(['published_at' => now()->addDay()]);

    $this->get(route('blog.show', $post->slug))
        ->assertInertia(fn (Assert $page) => $page->where('related', []));
});
