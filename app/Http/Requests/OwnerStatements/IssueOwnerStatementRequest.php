<?php

namespace App\Http\Requests\OwnerStatements;

use Illuminate\Foundation\Http\FormRequest;

class IssueOwnerStatementRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['revision' => ['required', 'integer', 'min:0', 'max:32767']];
    }

    public function revision(): int
    {
        return (int) $this->validated('revision');
    }
}
