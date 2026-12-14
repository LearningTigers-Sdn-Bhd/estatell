<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The text of a post, from the editor's Content tab, to save or to preview. The `can:admin` route middleware authorizes
 * this request.
 */
class UpdateBlogPostContentRequest extends FormRequest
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
        return [
            'body_markdown' => ['nullable', 'string', 'max:'.self::BODY_MAX],
        ];
    }

    public function markdown(): ?string
    {
        return $this->filled('body_markdown') ? $this->string('body_markdown')->toString() : null;
    }
}
