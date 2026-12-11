<?php

namespace App\Http\Requests\Reports;

use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SentEmailRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'filter' => ['sometimes', 'array:search,status,email,from,to'],
            'filter.search' => ['nullable', 'string', 'max:200'],
            'filter.status' => ['nullable', Rule::in([...array_column(MailStatus::cases(), 'value'), GuestEmailSendStatus::Queued->value, GuestEmailSendStatus::Skipped->value])],
            'filter.email' => ['nullable', Rule::enum(GuestEmail::class)],
            'filter.from' => ['nullable', 'date_format:Y-m-d'],
            'filter.to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filter.from'],
            'sort' => ['sometimes', 'string', 'in:sent_at,-sent_at'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'copy' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
