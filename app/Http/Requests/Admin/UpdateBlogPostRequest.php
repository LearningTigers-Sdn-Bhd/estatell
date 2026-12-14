<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogPost;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Everything on the edit page except the images. The `can:admin` route middleware authorizes this request.
 */
class UpdateBlogPostRequest extends FormRequest
{
    /** The longest post we accept, in characters of Markdown. About 15,000 words. */
    public const int BODY_MAX = 100000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var BlogPost $post */
        $post = $this->route('blogPost');

        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:'.BlogPostSlug::MAX_LENGTH, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_posts', 'slug')->ignore($post->id)],
            'excerpt' => ['required', 'string', 'max:300'],
            'body_markdown' => ['nullable', 'string', 'max:'.self::BODY_MAX],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => __('Use lower-case letters, numbers and single dashes only.'),
            'slug.unique' => __('Another post already uses this URL.'),
        ];
    }

    /**
     * @return array{title: string, slug: string|null, excerpt: string, body_markdown: string|null, seo_title: string|null, seo_description: string|null}
     */
    public function fields(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'excerpt' => $this->string('excerpt')->toString(),
            'body_markdown' => $this->filled('body_markdown') ? $this->string('body_markdown')->toString() : null,
            'seo_title' => $this->filled('seo_title') ? $this->string('seo_title')->toString() : null,
            'seo_description' => $this->filled('seo_description') ? $this->string('seo_description')->toString() : null,
        ];
    }
}
