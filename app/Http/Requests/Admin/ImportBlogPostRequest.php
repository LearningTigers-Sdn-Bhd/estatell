<?php

namespace App\Http\Requests\Admin;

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

    /** @var array{title: string, slug: string|null, excerpt: string, seo_title: string|null, seo_description: string|null} */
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
     * @return array{title: string, slug: string|null, excerpt: string, seo_title: string|null, seo_description: string|null}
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

        $data = array_merge([
            'title' => $post->title,
            'slug' => null,
            'excerpt' => $post->excerpt,
            'seo_title' => $post->seo_title,
            'seo_description' => $post->seo_description,
        ], $fileFields);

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
            'seo_title' => filled($data['seo_title']) ? (string) $data['seo_title'] : null,
            'seo_description' => filled($data['seo_description']) ? (string) $data['seo_description'] : null,
        ];
        $this->markdown = $file['markdown'];
    }
}
