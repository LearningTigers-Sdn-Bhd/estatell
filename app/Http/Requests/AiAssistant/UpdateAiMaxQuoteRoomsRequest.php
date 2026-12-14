<?php

namespace App\Http\Requests\AiAssistant;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAiMaxQuoteRoomsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'max_quote_rooms' => ['required', 'integer', 'between:1,10'],
        ];
    }

    public function maxQuoteRooms(): int
    {
        return $this->integer('max_quote_rooms');
    }
}
