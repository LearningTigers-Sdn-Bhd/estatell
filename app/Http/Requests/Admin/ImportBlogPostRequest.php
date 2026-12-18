<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\BlogPostFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Validator;

/**
 * One `.md` file to replace a post's Details fields and text. The front matter is checked with the same rules as the
 * Details tab; a key the file does not have keeps the post's value. Every problem is reported on `file`. The
 * `can:admin` route middleware authorizes this request.
 */
class ImportBlogPostRequest extends FormRequest
{
    /** The largest file we accept, in kilobytes. */
    public const int FILE_MAX_KB = 1024;

    /** @var array{title: string, slug: string|null, excerpt: string, blog_category_id: int|null, seo_title: string|null, seo_description: string|null, keywords: list<string>} */
    private array $fields;

    private string $markdown = '';

    private bool $slugIgnored = false;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:md', 'max:'.self::FILE_MAX_KB],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Choose a .md file.'),
            'file.extensions' => __('The file must be a .md file.'),
            'file.max' => __('The file must be 1 MB or smaller.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->readFile($validator);
        }];
    }

    /**
     * @return array{title: string, slug: string|null, excerpt: string, blog_category_id: int|null, seo_title: string|null, seo_description: string|null, keywords: list<string>}
     */
    public function fields(): array
    {
        return $this->fields;
    }

    public function markdown(): string
    {
        return $this->markdown;
    }

    /**
     * True when the file asks for another URL but the post was published, so the URL stays.
     */
    public function slugIgnored(): bool
    {
        return $this->slugIgnored;
    }

    private function readFile(Validator $validator): void
    {
        /** @var UploadedFile $upload */
        $upload = $this->file('file');
        $contents = (string) file_get_contents($upload->getRealPath());

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $validator->errors()->add('file', __('The file must be UTF-8 text.'));

            return;
        }

        $file = app(BlogPostFile::class)->read($contents);

        if ($file === null) {
            $validator->errors()->add('file', __('The front matter at the top of the file is not valid YAML.'));

            return;
        }

        /** @var BlogPost $post */
        $post = $this->route('blogPost');
        $fileFields = $file['fields'];

        if ($post->published_at !== null && array_key_exists('slug', $fileFields)) {
            $this->slugIgnored = $fileFields['slug'] !== $post->slug;
            unset($fileFields['slug']);
        }

        if (array_key_exists('category', $fileFields)) {
            $categorySlug = $fileFields['category'];
            unset($fileFields['category']);

            if (filled($categorySlug)) {
                $categoryId = is_string($categorySlug) ? BlogCategory::query()->where('slug', $categorySlug)->value('id') : null;

                if ($categoryId === null) {
                    $validator->errors()->add('file', __('No category has the URL :slug. Add it under Blog › Categories first.', ['slug' => is_scalar($categorySlug) ? (string) $categorySlug : '']));

                    return;
                }

                $fileFields['blog_category_id'] = $categoryId;
            } else {
                $fileFields['blog_category_id'] = null;
            }
        }

        $data = array_merge([
            'title' => $post->title,
            'slug' => null,
            'excerpt' => $post->excerpt,
            'blog_category_id' => $post->blog_category_id,
            'seo_title' => $post->seo_title,
            'seo_description' => $post->seo_description,
            'keywords' => $post->keywords()->pluck('keyword')->all(),
        ], $fileFields);

        // YAML reads a number as a number; a keyword is always text.
        if (is_array($data['keywords'])) {
            $data['keywords'] = array_map(fn (mixed $keyword): mixed => is_scalar($keyword) ? trim((string) $keyword) : $keyword, $data['keywords']);
        } elseif ($data['keywords'] === null) {
            $data['keywords'] = [];
        }

        $check = ValidatorFactory::make(
            [...$data, 'body_markdown' => $file['markdown']],
            [...UpdateBlogPostRequest::fieldRules($post), 'body_markdown' => ['string', 'max:'.UpdateBlogPostContentRequest::BODY_MAX]],
            new UpdateBlogPostRequest()->messages(),
        );

        if ($check->fails()) {
            foreach ($check->errors()->all() as $message) {
                $validator->errors()->add('file', $message);
            }

            return;
        }

        $this->fields = [
            'title' => (string) $data['title'],
            'slug' => filled($data['slug']) ? (string) $data['slug'] : null,
            'excerpt' => (string) $data['excerpt'],
            'blog_category_id' => $data['blog_category_id'] === null ? null : (int) $data['blog_category_id'],
            'seo_title' => filled($data['seo_title']) ? (string) $data['seo_title'] : null,
            'seo_description' => filled($data['seo_description']) ? (string) $data['seo_description'] : null,
            'keywords' => array_values(array_map(strval(...), (array) $data['keywords'])),
        ];
        $this->markdown = $file['markdown'];
    }
}
