<?php

use App\Actions\Platform\CreateBlogPost;
use App\Actions\Platform\DeleteBlogPost;
use App\Actions\Platform\PublishBlogPost;
use App\Actions\Platform\UnpublishBlogPost;
use App\Actions\Platform\UpdateBlogPost;
use App\Actions\Platform\UpdateBlogPostContent;
use App\Enums\BlogPostPublishRefusal;
use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;
use Illuminate\Database\QueryException;

/**
 * @param  array<string, mixed>  $overrides
 * @return array{title: string, slug?: string|null, excerpt: string, body_markdown: string, seo_title?: string|null, seo_description?: string|null}
 */
function blogPostData(array $overrides = []): array
{
    return [
        'title' => 'How to Cut OTA Commission',
        'excerpt' => 'Five steps to more direct bookings.',
        'body_markdown' => "## Why it matters\n\nOTAs take **15%**.",
        ...$overrides,
    ];
}

test('the renderer strips raw HTML and unsafe links', function () {
    $html = app(BlogMarkdown::class)->toHtml("Hi <script>alert(1)</script> <img src=x onerror=alert(1)>\n\n[click](javascript:alert(1))");

    expect($html)->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('javascript:');
});

test('the renderer gives headings an id and opens other sites in a new tab', function () {
    config(['app.url' => 'https://estatell.com']);

    $html = app(BlogMarkdown::class)->toHtml("## Why it matters\n\n[ours](https://estatell.com/blog) [theirs](https://example.com)\n\n| a | b |\n|---|---|\n| 1 | 2 |");

    expect($html)->toContain('<h2 id="section-why-it-matters">Why it matters</h2>')
        ->toContain('<a href="https://estatell.com/blog">ours</a>')
        ->toContain('<a rel="noopener noreferrer" target="_blank" href="https://example.com">theirs</a>')
        ->toContain('<table>')
        ->and(app(BlogMarkdown::class)->toHtml('## Top'))->toBe("<h2 id=\"section-top\">Top</h2>\n");
});

test('a new post is a draft with HTML rendered and a slug from its title', function () {
    $admin = User::factory()->admin()->create();

    $post = app(CreateBlogPost::class)($admin, blogPostData());

    expect($post->status)->toBe(BlogPostStatus::Draft)
        ->and($post->slug)->toBe('how-to-cut-ota-commission')
        ->and($post->published_at)->toBeNull()
        ->and($post->body_html)->toContain('<strong>15%</strong>');
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.created', 'subject_id' => $post->id, 'causer_id' => $admin->id]);
});

test('a taken slug gets a number', function () {
    $admin = User::factory()->admin()->create();
    BlogPost::factory()->create(['slug' => 'how-to-cut-ota-commission']);

    $post = app(CreateBlogPost::class)($admin, blogPostData());

    expect($post->slug)->toBe('how-to-cut-ota-commission-2');
});

test('an update may change the slug of a post never published and leaves the text alone', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['body_markdown' => 'Kept', 'body_html' => '<p>Kept</p>']);

    $post = app(UpdateBlogPost::class)($admin, $post, blogPostData(['slug' => 'Direct Bookings']));

    expect($post->slug)->toBe('direct-bookings')
        ->and($post->body_markdown)->toBe('Kept')
        ->and($post->body_html)->toBe('<p>Kept</p>');
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.updated', 'subject_id' => $post->id]);
});

test('saving the text renders the HTML again', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create();

    $post = app(UpdateBlogPostContent::class)($admin, $post, 'New *text*');

    expect($post->body_markdown)->toBe('New *text*')
        ->and($post->body_html)->toContain('<em>text</em>');
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.content-updated', 'subject_id' => $post->id]);
});

test('an update keeps the slug of a post that was published once', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->published()->create(['slug' => 'old-link']);
    app(UnpublishBlogPost::class)($admin, $post);

    $post = app(UpdateBlogPost::class)($admin, $post, blogPostData(['slug' => 'new-link']));

    expect($post->slug)->toBe('old-link');
});

test('publishing sets the publish time once and keeps it when published again', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create();

    expect(app(PublishBlogPost::class)($admin, $post))->toBeNull();
    $firstPublishedAt = $post->refresh()->published_at;
    expect($post->status)->toBe(BlogPostStatus::Published)->and($firstPublishedAt)->toEqual(now());

    $this->travel(2)->days();
    app(UnpublishBlogPost::class)($admin, $post);
    app(PublishBlogPost::class)($admin, $post);

    expect($post->refresh()->published_at)->toEqual($firstPublishedAt);
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.published', 'subject_id' => $post->id]);
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.unpublished', 'subject_id' => $post->id]);
});

test('publishing a published post or unpublishing a draft changes nothing', function () {
    $admin = User::factory()->admin()->create();
    $published = BlogPost::factory()->published()->create();
    $draft = BlogPost::factory()->create();

    expect(app(PublishBlogPost::class)($admin, $published))->toBe(BlogPostPublishRefusal::AlreadyPublished)
        ->and(app(UnpublishBlogPost::class)($admin, $draft))->toBeFalse();
    $this->assertDatabaseMissing('activity_log', ['event' => 'blog-post.published']);
    $this->assertDatabaseMissing('activity_log', ['event' => 'blog-post.unpublished']);
});

test('a post with no text cannot be published', function () {
    $admin = User::factory()->admin()->create();
    $post = app(CreateBlogPost::class)($admin, ['title' => 'Coming soon', 'excerpt' => 'Soon.']);

    expect(app(PublishBlogPost::class)($admin, $post))->toBe(BlogPostPublishRefusal::NoText)
        ->and($post->refresh()->status)->toBe(BlogPostStatus::Draft);
    $this->assertDatabaseMissing('activity_log', ['event' => 'blog-post.published']);
});

test('the public scope shows only published posts', function () {
    $published = BlogPost::factory()->published()->create();
    BlogPost::factory()->create();
    BlogPost::factory()->published()->create(['published_at' => now()->addDay()]);

    expect(BlogPost::query()->published()->pluck('id')->all())->toBe([$published->id]);
});

test('the database refuses a published post without a publish time', function () {
    BlogPost::factory()->create(['status' => BlogPostStatus::Published, 'published_at' => null]);
})->throws(QueryException::class);

test('deleting a post removes it and logs the slug', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['slug' => 'gone']);

    app(DeleteBlogPost::class)($admin, $post);

    $this->assertModelMissing($post);
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.deleted', 'subject_id' => $post->id]);
});

test('a scheduled post stays off the public blog until its time', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create();

    expect(app(PublishBlogPost::class)($admin, $post, now()->addDay()))->toBeNull();
    expect($post->refresh()->status)->toBe(BlogPostStatus::Published)
        ->and($post->published_at)->toEqual(now()->addDay())
        ->and(BlogPost::query()->published()->exists())->toBeFalse();
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.scheduled', 'subject_id' => $post->id]);

    $this->travel(1)->day();

    expect(BlogPost::query()->published()->pluck('id')->all())->toBe([$post->id]);
});

test('a schedule less than five minutes ahead is refused', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create();

    expect(app(PublishBlogPost::class)($admin, $post, now()->addMinutes(4)))->toBe(BlogPostPublishRefusal::TooSoon)
        ->and($post->refresh()->status)->toBe(BlogPostStatus::Draft)
        ->and($post->published_at)->toBeNull();
    $this->assertDatabaseMissing('activity_log', ['event' => 'blog-post.scheduled']);
});

test('a post that was live keeps its first date and cannot be scheduled', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->published()->create();
    app(UnpublishBlogPost::class)($admin, $post);

    expect(app(PublishBlogPost::class)($admin, $post, now()->addDay()))->toBe(BlogPostPublishRefusal::WasLive)
        ->and($post->refresh()->status)->toBe(BlogPostStatus::Draft)
        ->and($post->published_at)->toEqual(now()->subDay());
});

test('publishing a scheduled post now replaces its time, and scheduling again moves it', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create();
    app(PublishBlogPost::class)($admin, $post, now()->addDay());

    expect(app(PublishBlogPost::class)($admin, $post, now()->addDays(3)))->toBeNull()
        ->and($post->refresh()->published_at)->toEqual(now()->addDays(3));

    expect(app(PublishBlogPost::class)($admin, $post))->toBeNull()
        ->and($post->refresh()->published_at)->toEqual(now())
        ->and(BlogPost::query()->published()->pluck('id')->all())->toBe([$post->id]);
});

test('cancelling a schedule makes a draft with no publish time, so the URL unlocks', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['slug' => 'old-link']);
    app(PublishBlogPost::class)($admin, $post, now()->addDay());

    expect(app(UnpublishBlogPost::class)($admin, $post))->toBeTrue()
        ->and($post->refresh()->status)->toBe(BlogPostStatus::Draft)
        ->and($post->published_at)->toBeNull();
    $this->assertDatabaseHas('activity_log', ['event' => 'blog-post.unscheduled', 'subject_id' => $post->id]);

    app(UpdateBlogPost::class)($admin, $post, blogPostData(['slug' => 'new-link']));

    expect($post->refresh()->slug)->toBe('new-link');
});
