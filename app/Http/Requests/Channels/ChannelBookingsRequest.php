<?php

namespace App\Http\Requests\Channels;

use App\Enums\ChannelBookingDate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filters of a Channel Manager Bookings list, hotel or admin.
 */
class ChannelBookingsRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:20'],
            'channel' => ['nullable', 'string', 'max:60'],
            'date' => ['nullable', Rule::enum(ChannelBookingDate::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * @return array{search: string, status: string, channel: string, date: string, from: string, to: string}
     */
    public function filters(): array
    {
        return [
            'search' => trim((string) $this->validated('search')),
            'status' => (string) $this->validated('status'),
            'channel' => (string) $this->validated('channel'),
            'date' => (string) ($this->validated('date') ?? ChannelBookingDate::Arrival->value),
            'from' => (string) $this->validated('from'),
            'to' => (string) $this->validated('to'),
        ];
    }
}
