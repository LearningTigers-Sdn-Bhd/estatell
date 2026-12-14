<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogPost;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The editor's Details tab: everything but the text and the images. The `can:admin` route middleware authorizes this
 * request.
 */
class UpdateBlogPostRequest extends FormRequest
{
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

        return self::fieldRules($post);
    }

    /**
     * The Details tab rules, shared with an imported `.md` file.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function fieldRules(BlogPost $post): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:'.BlogPostSlug::MAX_LENGTH, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_posts', 'slug')->ignore($post->id)],
            'excerpt' => ['required', 'string', 'max:300'],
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
     * @return array{title: string, slug: string|null, excerpt: string, seo_title: string|null, seo_description: string|null}
     */
    public function fields(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'excerpt' => $this->string('excerpt')->toString(),
            'seo_title' => $this->filled('seo_title') ? $this->string('seo_title')->toString() : null,
            'seo_description' => $this->filled('seo_description') ? $this->string('seo_description')->toString() : null,
        ];
    }
}
