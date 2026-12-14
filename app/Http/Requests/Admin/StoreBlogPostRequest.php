<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The title and excerpt of a new draft. The `can:admin` route middleware authorizes this request.
 */
class StoreBlogPostRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:150'],
            'excerpt' => ['required', 'string', 'max:300'],
        ];
    }

    /**
     * @return array{title: string, excerpt: string}
     */
    public function fields(): array
    {
        return [
            'title' => $this->string('title')->toString(),
            'excerpt' => $this->string('excerpt')->toString(),
        ];
    }
}
