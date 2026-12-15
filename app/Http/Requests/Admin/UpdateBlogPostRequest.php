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

        return [
            ...self::fieldRules($post),
            'category_name' => ['nullable', 'string', 'max:60'],
            'category_description' => ['nullable', 'string', 'max:160'],
        ];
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
            'slug' => ['nullable', 'string', 'max:'.BlogPostSlug::MAX_LENGTH, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(BlogPostSlug::RESERVED), Rule::unique('blog_posts', 'slug')->ignore($post->id)],
            'excerpt' => ['required', 'string', 'max:300'],
            'blog_category_id' => ['nullable', 'integer', Rule::exists('blog_categories', 'id')],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            'keywords' => ['nullable', 'array', 'max:'.BlogPost::KEYWORDS_MAX],
            'keywords.*' => ['required', 'string', 'max:'.BlogPost::KEYWORD_MAX_LENGTH, 'distinct:ignore_case'],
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
            'slug.not_in' => __('This URL is used by the blog itself. Pick another.'),
            'blog_category_id.exists' => __('This category no longer exists. Pick another.'),
            'keywords.array' => __('Keywords must be a list.'),
            'keywords.max' => __('Use up to :max keywords.'),
            'keywords.*.required' => __('A keyword cannot be empty.'),
            'keywords.*.string' => __('Each keyword must be text.'),
            'keywords.*.max' => __('Each keyword can be up to :max characters.'),
            'keywords.*.distinct' => __('Each keyword can be in the list only once.'),
        ];
    }

    /**
     * `category_name` is a name typed in the Category picker: the category with that name, or a new one, when it saves.
     * `category_description` is used only when the category is new.
     *
     * @return array{title: string, slug: string|null, excerpt: string, blog_category_id: int|null, category_name: string|null, category_description: string|null, seo_title: string|null, seo_description: string|null, keywords: list<string>}
     */
    public function fields(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'excerpt' => $this->string('excerpt')->toString(),
            'blog_category_id' => $this->filled('blog_category_id') ? $this->integer('blog_category_id') : null,
            'category_name' => $this->filled('category_name') ? $this->string('category_name')->trim()->toString() : null,
            'category_description' => $this->filled('category_description') ? $this->string('category_description')->trim()->toString() : null,
            'seo_title' => $this->filled('seo_title') ? $this->string('seo_title')->toString() : null,
            'seo_description' => $this->filled('seo_description') ? $this->string('seo_description')->toString() : null,
            'keywords' => array_values(array_map(strval(...), $this->array('keywords'))),
        ];
    }
}
