<?php

namespace App\Http\Requests\Channels;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The filters of the admin Channel Manager Activity page.
 */
class ChannelActivityRequest extends FormRequest
{
    /**
     * The route middleware authorizes this request.
     */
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
            'status' => ['nullable', 'in:waiting,sent,refused'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{status: string, search: string, from: string, to: string}
     */
    public function filters(): array
    {
        return [
            'status' => (string) $this->validated('status'),
            'search' => trim((string) $this->validated('search')),
            'from' => (string) $this->validated('from'),
            'to' => (string) $this->validated('to'),
        ];
    }
}
