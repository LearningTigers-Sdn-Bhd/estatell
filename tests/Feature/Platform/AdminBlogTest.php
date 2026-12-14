<?php

use App\Actions\Platform\UpdateBlogPostContent;
use App\Enums\BlogPostStatus;
use App\Http\Requests\Admin\UpdateBlogPostContentRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function () {
    Storage::fake(config('filesystems.public_media'));
});

test('an admin sees every post on the blog list', function () {
    BlogPost::factory()->published()->create(['title' => 'Live post']);
    BlogPost::factory()->create(['title' => 'Draft post']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.blog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/blog/index')
            ->has('posts', 2)
        );
});

test('an admin starts a draft and lands in the editor', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.store'), ['title' => 'Direct bookings in 2027', 'excerpt' => 'What changes.'])
        ->assertRedirect(route('admin.blog.edit', BlogPost::query()->sole()));

    expect(BlogPost::query()->sole())
        ->slug->toBe('direct-bookings-in-2027')
        ->status->toBe(BlogPostStatus::Draft);
});

test('a new draft needs a title and an excerpt', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.store'), ['title' => '', 'excerpt' => ''])
        ->assertSessionHasErrors(['title', 'excerpt']);

    expect(BlogPost::query()->count())->toBe(0);
});

test('the editor opens on the details tab and has a content tab', function () {
    $post = BlogPost::factory()->create(['body_markdown' => '## Hello', 'body_html' => '<h2 id="hello">Hello</h2>']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.blog.edit', $post))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/blog/edit')
            ->where('tab', 'details')
            ->where('post.bodyHtml', '<h2 id="hello">Hello</h2>')
            ->where('post.slugLocked', false)
            ->where('post.coverUrl', null)
            ->where('blogUrl', rtrim((string) config('app.url'), '/').'/blog')
        );

    $this->actingAs($admin)
        ->get(route('admin.blog.content', $post))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/blog/edit')
            ->where('tab', 'content')
            ->where('post.bodyMarkdown', '## Hello')
            ->where('imageMaxKb', BlogPost::IMAGE_MAX_KB)
        );
});

test('saving the details tab keeps the text', function () {
    $post = BlogPost::factory()->create(['body_markdown' => 'Kept']);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.blog.update', $post), [
            'title' => 'New title',
            'slug' => 'new-title',
            'excerpt' => 'New excerpt.',
            'seo_title' => '',
            'seo_description' => 'For search.',
        ])
        ->assertRedirect(route('admin.blog.edit', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post saved.']);

    expect($post->refresh())
        ->title->toBe('New title')
        ->slug->toBe('new-title')
        ->body_markdown->toBe('Kept')
        ->seo_title->toBeNull()
        ->seo_description->toBe('For search.');
});

test('saving the content tab renders the HTML again', function () {
    $post = BlogPost::factory()->create(['title' => 'Kept']);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.blog.content.update', $post), ['body_markdown' => '**Bold** words'])
        ->assertRedirect(route('admin.blog.content', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post saved.']);

    expect($post->refresh())
        ->title->toBe('Kept')
        ->body_html->toContain('<strong>Bold</strong>');
});

test('the preview renders unsaved text without saving it', function () {
    $post = BlogPost::factory()->create(['body_markdown' => 'Saved']);

    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.blog.preview', $post), ['body_markdown' => '**Bold** <script>alert(1)</script>'])
        ->assertOk()
        ->assertJsonPath('html', fn (string $html) => str_contains($html, '<strong>Bold</strong>') && ! str_contains($html, '<script'));

    expect($post->refresh()->body_markdown)->toBe('Saved');
});

test('text longer than the limit is refused', function () {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.blog.content.update', $post), ['body_markdown' => str_repeat('a', UpdateBlogPostContentRequest::BODY_MAX + 1)])
        ->assertSessionHasErrors('body_markdown');
});

test('a slug must be lower case with dashes and not used by another post', function () {
    BlogPost::factory()->create(['slug' => 'taken']);
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'slug' => 'Not OK!'])
        ->assertSessionHasErrors(['slug' => 'Use lower-case letters, numbers and single dashes only.']);

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'slug' => 'taken'])
        ->assertSessionHasErrors(['slug' => 'Another post already uses this URL.']);
});

test('publishing an empty post shows why it was refused', function () {
    $post = BlogPost::factory()->create(['body_markdown' => '']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.publish', $post))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Write the post before you publish it.']);

    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);
});

test('an admin publishes a post and moves it back to draft', function () {
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.blog.publish', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post published.']);
    expect($post->refresh()->status)->toBe(BlogPostStatus::Published);

    $this->actingAs($admin)
        ->post(route('admin.blog.unpublish', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post moved back to draft.']);
    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);
});

test('an admin uploads and removes the cover image', function () {
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.blog.cover.store', $post), ['image' => UploadedFile::fake()->image('cover.jpg', 1600, 900)])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Cover image uploaded.']);
    expect($post->refresh()->getMedia(BlogPost::COVER))->toHaveCount(1);

    $this->actingAs($admin)
        ->delete(route('admin.blog.cover.destroy', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Cover image removed.']);
    expect($post->refresh()->getMedia(BlogPost::COVER))->toHaveCount(0);
});

test('a file that is not an image is refused', function () {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.cover.store', $post), ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors(['image' => 'The image must be a JPEG, PNG or WebP file.']);

    expect($post->refresh()->getMedia(BlogPost::COVER))->toHaveCount(0);
});

test('an image for the post body comes back as a URL for the markdown', function () {
    $post = BlogPost::factory()->create();

    $url = $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.images.store', $post), ['image' => UploadedFile::fake()->image('room.png', 2000, 1200)])
        ->assertOk()
        ->json('url');

    expect($url)->toBe($post->refresh()->getFirstMedia(BlogPost::IMAGES)->getUrl('inline'))
        ->and($url)->toContain('/storage/blog/');
});

test('saving the text deletes inline images that neither the old nor the new text uses', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['body_markdown' => '']);
    $upload = fn (string $name): string => $this->actingAs($admin)
        ->post(route('admin.blog.images.store', $post), ['image' => UploadedFile::fake()->image($name)])
        ->json('url');
    $kept = $upload('kept.png');
    $removed = $upload('removed.png');

    $save = fn (string $markdown) => $this->actingAs($admin)
        ->put(route('admin.blog.content.update', $post), ['body_markdown' => $markdown])
        ->assertSessionHasNoErrors();

    $save("![Kept]({$kept})\n\n![Removed]({$removed})");
    $save("![Kept]({$kept})");

    expect($post->refresh()->getMedia(BlogPost::IMAGES))->toHaveCount(2);

    $save("![Kept]({$kept})\n\nMore words.");

    $images = $post->refresh()->getMedia(BlogPost::IMAGES);
    expect($images)->toHaveCount(1)
        ->and($images->first()->getUrl('inline'))->toBe($kept);
});

test('a text save that rolls back keeps the image files', function () {
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['body_markdown' => '']);
    $this->actingAs($admin)->post(route('admin.blog.images.store', $post), ['image' => UploadedFile::fake()->image('unused.png')]);

    try {
        DB::transaction(function () use ($admin, $post): void {
            app(UpdateBlogPostContent::class)($admin, $post, 'No images any more.');

            throw new RuntimeException('The save failed.');
        });
    } catch (RuntimeException) {
    }

    $image = $post->refresh()->getFirstMedia(BlogPost::IMAGES);
    expect($post->body_markdown)->toBe('')
        ->and($image)->toBeInstanceOf(Media::class)
        ->and(Storage::disk($image->disk)->exists($image->getPathRelativeToRoot()))->toBeTrue();
});

test('an admin deletes a post', function () {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.blog.destroy', $post))
        ->assertRedirect(route('admin.blog.index'))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post deleted.']);

    $this->assertModelMissing($post);
});

test('blog writes require support two factor when enabled', function () {
    config(['estatell.support_require_two_factor' => true]);
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->from(route('admin.blog.edit', $post))
        ->post(route('admin.blog.publish', $post))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);
});

test('staff and guests cannot reach the blog admin', function () {
    $post = BlogPost::factory()->create();

    $this->get(route('admin.blog.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.blog.index'))->assertNotFound();
    $this->get(route('admin.blog.edit', $post))->assertNotFound();
    $this->get(route('admin.blog.content', $post))->assertNotFound();
    $this->put(route('admin.blog.content.update', $post), ['body_markdown' => 'x'])->assertNotFound();
    $this->post(route('admin.blog.preview', $post), ['body_markdown' => 'x'])->assertNotFound();
    $this->post(route('admin.blog.store'), ['title' => 'T', 'excerpt' => 'E'])->assertNotFound();
    $this->post(route('admin.blog.publish', $post))->assertNotFound();
    $this->delete(route('admin.blog.destroy', $post))->assertNotFound();
    $this->post(route('admin.blog.images.store', $post), ['image' => UploadedFile::fake()->image('x.jpg')])->assertNotFound();

    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);
});

test('an admin schedules a post in Malaysia time and the list shows it as scheduled', function () {
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.blog.publish', $post), ['publish_at' => '2026-10-20T09:00'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post scheduled for 20 Oct 2026, 09:00.']);

    expect($post->refresh()->published_at->toIso8601String())->toBe('2026-10-20T01:00:00+00:00');

    $this->actingAs($admin)
        ->get(route('admin.blog.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.status.value', 'scheduled')
            ->where('posts.0.live', false)
            ->where('posts.0.publishedAt', null)
            ->where('posts.0.scheduledFor', '2026-10-20 09:00')
        );
});

test('a schedule time that is too soon shows under the field', function () {
    $post = BlogPost::factory()->create();

    // The frozen clock is 20:00 in Malaysia.
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.publish', $post), ['publish_at' => '2026-10-14T20:03'])
        ->assertSessionHasErrors(['publish_at' => 'Pick a time at least 5 minutes from now.']);

    expect($post->refresh()->status)->toBe(BlogPostStatus::Draft);
});

test('publishing a scheduled post now and cancelling a schedule say what changed', function () {
    $admin = User::factory()->admin()->create();
    $early = BlogPost::factory()->published()->create(['published_at' => '2026-10-20 01:00:00']);
    $cancelled = BlogPost::factory()->published()->create(['published_at' => '2026-10-20 01:00:00']);

    $this->actingAs($admin)
        ->post(route('admin.blog.publish', $early))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Published now instead of 20 Oct 2026, 09:00.']);
    expect($early->refresh()->published_at)->toEqual(now());

    $this->actingAs($admin)
        ->post(route('admin.blog.unpublish', $cancelled))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Schedule cancelled. The post is a draft again.']);
    expect($cancelled->refresh()->published_at)->toBeNull();
});

test('the details tab saves the category and refuses the reserved URL', function () {
    $category = BlogCategory::factory()->create();
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'blog_category_id' => $category->id])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBe($category->id);

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'slug' => 'category', 'blog_category_id' => 999])
        ->assertSessionHasErrors([
            'slug' => 'This URL is used by the blog itself. Pick another.',
            'blog_category_id' => 'This category no longer exists. Pick another.',
        ]);

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'blog_category_id' => ''])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBeNull();
});

test('a post made from the title category gets another URL', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.store'), ['title' => 'Category', 'excerpt' => 'E.']);

    expect(BlogPost::query()->sole()->slug)->toBe('category-2');
});

test('a category name typed in the picker is added on save, or matches one ignoring case', function () {
    $pricing = BlogCategory::factory()->create(['name' => 'Pricing']);
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'blog_category_id' => '', 'category_name' => ' pricing ', 'category_description' => 'Ignored for an existing one.'])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBe($pricing->id);

    $this->actingAs($admin)
        ->put(route('admin.blog.update', $post), ['title' => 'T', 'excerpt' => 'E', 'blog_category_id' => '', 'category_name' => 'Front desk', 'category_description' => 'Check-in and guest care.'])
        ->assertSessionHasNoErrors();

    $added = BlogCategory::query()->where('name', 'Front desk')->sole();
    expect($added->slug)->toBe('front-desk')
        ->and($added->description)->toBe('Check-in and guest care.')
        ->and($pricing->refresh()->description)->not->toBe('Ignored for an existing one.')
        ->and($post->refresh()->blog_category_id)->toBe($added->id);
});
