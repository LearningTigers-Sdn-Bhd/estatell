<?php

use App\Actions\Platform\ImportBlogPost;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

function blogMarkdownFile(string $contents, string $name = 'post.md'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

test('an import replaces the details and the text', function () {
    $post = BlogPost::factory()->create(['body_markdown' => 'Old text', 'seo_title' => 'Old search title']);

    $file = <<<'MD'
        ---
        title: How to price rooms
        slug: how-to-price-rooms
        excerpt: Five simple rules.
        seo_description: Five rules for small hotels.
        author: Someone
        ---

        ## Why it matters

        Small hotels often guess.
        MD;

    $this->actingAs(User::factory()->admin()->create())
        ->from(route('admin.blog.content', $post))
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile($file)])
        ->assertRedirect(route('admin.blog.content', $post))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post imported.']);

    expect($post->refresh())
        ->title->toBe('How to price rooms')
        ->slug->toBe('how-to-price-rooms')
        ->excerpt->toBe('Five simple rules.')
        ->seo_title->toBe('Old search title')
        ->seo_description->toBe('Five rules for small hotels.')
        ->body_markdown->toBe("## Why it matters\n\nSmall hotels often guess.")
        ->body_html->toContain('<h2 id="section-why-it-matters">Why it matters</h2>');

    expect(Activity::query()->where('event', 'blog-post.imported')->count())->toBe(1);
});

test('a published post keeps its URL on import', function () {
    $post = BlogPost::factory()->published()->create(['slug' => 'live-post']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("---\nslug: another-url\n---\nNew text")])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Post imported. The URL stays /blog/live-post because the post was published.']);

    expect($post->refresh())
        ->slug->toBe('live-post')
        ->body_markdown->toBe('New text');
});

test('a bad file is refused and nothing changes', function (UploadedFile $file, string $message) {
    $post = BlogPost::factory()->create(['title' => 'Kept', 'body_markdown' => 'Kept text']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.import', $post), ['file' => $file])
        ->assertSessionHasErrors(['file' => $message]);

    expect($post->refresh())
        ->title->toBe('Kept')
        ->body_markdown->toBe('Kept text');
    expect(Activity::query()->where('event', 'blog-post.imported')->count())->toBe(0);
})->with([
    'not markdown' => [fn () => blogMarkdownFile('Text', 'post.txt'), 'The file must be a .md file.'],
    'bad yaml' => [fn () => blogMarkdownFile("---\ntitle: [unclosed\n---\nText"), 'The front matter at the top of the file is not valid YAML.'],
    'title too long' => [fn () => blogMarkdownFile("---\ntitle: ".str_repeat('a', 151)."\n---\nText"), 'The title field must not be greater than 150 characters.'],
    'empty excerpt' => [fn () => blogMarkdownFile("---\nexcerpt: ''\n---\nText"), 'The excerpt field is required.'],
]);

test('an export downloads the saved post as a markdown file', function () {
    $post = BlogPost::factory()->create([
        'title' => 'How to price rooms',
        'slug' => 'how-to-price-rooms',
        'excerpt' => 'Five simple rules: start low.',
        'seo_title' => null,
        'seo_description' => 'For small hotels.',
        'body_markdown' => "## Why it matters\n\nText.",
    ]);

    $response = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.blog.export', $post))
        ->assertOk()
        ->assertDownload('how-to-price-rooms.md');

    expect($response->streamedContent())->toBe(<<<'MD'
        ---
        title: 'How to price rooms'
        slug: how-to-price-rooms
        excerpt: 'Five simple rules: start low.'
        seo_description: 'For small hotels.'
        ---

        ## Why it matters

        Text.

        MD);
});

test('an exported file imports back to the same post', function () {
    $post = BlogPost::factory()->create(['excerpt' => 'Rules: one, two.', 'body_markdown' => "## Hello\n\n![Room](https://example.com/room.jpg)"]);
    $admin = User::factory()->admin()->create();

    $exported = $this->actingAs($admin)->get(route('admin.blog.export', $post))->streamedContent();
    $before = $post->refresh()->only(['title', 'slug', 'excerpt', 'seo_title', 'seo_description', 'body_markdown']);

    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile($exported)])
        ->assertSessionHasNoErrors();

    expect($post->refresh()->only(array_keys($before)))->toBe($before);
});

test('staff cannot import or export', function () {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.blog.export', $post))->assertNotFound();
    $this->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile('Text')])->assertNotFound();
});

test('an import sets the category from its URL, and an empty one clears it', function () {
    $category = BlogCategory::factory()->create(['slug' => 'pricing']);
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("---\ncategory: pricing\n---\nText")])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBe($category->id);

    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("---\ntitle: Kept category\n---\nText")])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBe($category->id);

    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("---\ncategory:\n---\nText")])
        ->assertSessionHasNoErrors();
    expect($post->refresh()->blog_category_id)->toBeNull();
});

test('an import with an unknown category is refused', function () {
    $post = BlogPost::factory()->create(['body_markdown' => 'Old']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("---\ncategory: nope\n---\nNew")])
        ->assertSessionHasErrors(['file' => 'No category has the URL nope. Add it under Blog › Categories first.']);

    expect($post->refresh()->body_markdown)->toBe('Old');
});

test('an export writes the category URL', function () {
    $post = BlogPost::factory()->for(BlogCategory::factory()->state(['slug' => 'pricing']), 'category')->create();

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.blog.export', $post));

    expect($response->streamedContent())->toContain("category: pricing\n");
});

test('an import deletes unused inline images only once the new text is saved', function () {
    Storage::fake(config('filesystems.public_media'));
    $admin = User::factory()->admin()->create();
    $post = BlogPost::factory()->create(['body_markdown' => '']);
    $upload = fn (string $name): string => $this->actingAs($admin)
        ->post(route('admin.blog.images.store', $post), ['image' => UploadedFile::fake()->image($name)])
        ->json('url');
    $kept = $upload('kept.png');
    $upload('unused.png');
    $fields = ['title' => $post->title, 'slug' => null, 'excerpt' => $post->excerpt, 'blog_category_id' => null, 'seo_title' => null, 'seo_description' => null];

    try {
        DB::transaction(function () use ($admin, $post, $fields, $kept): void {
            app(ImportBlogPost::class)($admin, $post, $fields, "![Kept]({$kept})");

            throw new RuntimeException('The save failed.');
        });
    } catch (RuntimeException) {
    }

    $images = $post->refresh()->getMedia(BlogPost::IMAGES);
    expect($images)->toHaveCount(2)
        ->and($images->every(fn (Media $media): bool => Storage::disk($media->disk)->exists($media->getPathRelativeToRoot())))->toBeTrue();

    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => blogMarkdownFile("![Kept]({$kept})")])
        ->assertSessionHasNoErrors();

    $images = $post->refresh()->getMedia(BlogPost::IMAGES);
    expect($images)->toHaveCount(1)
        ->and($images->first()->getUrl('inline'))->toBe($kept);
});
