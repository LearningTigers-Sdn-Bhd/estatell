<?php

namespace App\Http\Requests\Admin;

use App\Models\BlogCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Add or edit a blog category. An empty URL is made from the name. The `can:admin` route middleware authorizes this
 * request.
 */
class BlogCategoryRequest extends FormRequest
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
        return [
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['nullable', 'string', 'max:'.BlogCategory::SLUG_MAX_LENGTH, 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('blog_categories', 'slug')->ignore($this->category()?->id)],
            'description' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * Names are unique ignoring case, like the database index.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('name')) {
                return;
            }

            $taken = BlogCategory::query()
                ->whereRaw('lower(name) = ?', [mb_strtolower($this->string('name')->trim()->toString())])
                ->when($this->category() !== null, fn ($query) => $query->whereKeyNot($this->category()?->id))
                ->exists();

            if ($taken) {
                $validator->errors()->add('name', __('Another category already has this name.'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => __('Use lower-case letters, numbers and single dashes only.'),
            'slug.unique' => __('Another category already uses this URL.'),
        ];
    }

    /**
     * @return array{name: string, slug: string|null, description: string|null}
     */
    public function fields(): array
    {
        return [
            'name' => $this->string('name')->trim()->toString(),
            'slug' => $this->filled('slug') ? $this->string('slug')->toString() : null,
            'description' => $this->filled('description') ? $this->string('description')->trim()->toString() : null,
        ];
    }

    private function category(): ?BlogCategory
    {
        $category = $this->route('blogCategory');

        return $category instanceof BlogCategory ? $category : null;
    }
}
