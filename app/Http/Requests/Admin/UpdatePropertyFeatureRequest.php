<?php

namespace App\Http\Requests\Admin;

use App\Enums\PlatformFeature;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePropertyFeatureRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var PlatformFeature $feature */
        $feature = $this->route('feature');

        return [
            'active' => ['required', 'boolean'],
            // Features with parts only: the ticked lock providers (Door locks) or modes (Transportation). Left out means every part.
            'providers' => ['nullable', 'array', 'min:1'],
            'providers.*' => ['string', Rule::in(array_column($feature->choiceOptions() ?? [], 'value')), 'distinct'],
        ];
    }
}
