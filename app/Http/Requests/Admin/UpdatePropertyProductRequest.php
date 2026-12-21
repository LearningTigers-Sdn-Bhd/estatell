<?php

namespace App\Http\Requests\Admin;

use App\Enums\PropertyProduct;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyProductRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['product' => ['required', Rule::enum(PropertyProduct::class)]];
    }

    public function product(): PropertyProduct
    {
        return PropertyProduct::from($this->validated('product'));
    }
}
