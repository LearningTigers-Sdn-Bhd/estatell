<?php

namespace App\Http\Requests\Facilities;

use App\Enums\FacilityKind;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Move a facility to the other settings page: Activities or Facilities. */
class ChangeFacilityKindRequest extends FormRequest
{
    /**
     * The `can:settings.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The new kind must be the other one. The page's own kind is the route's `kind` default, bound to the enum.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $pageKind = $this->route('kind');

        return [
            'kind' => ['required', Rule::enum(FacilityKind::class)->except($pageKind instanceof FacilityKind ? [$pageKind] : [])],
        ];
    }

    public function kind(): FacilityKind
    {
        return FacilityKind::from((string) $this->validated('kind'));
    }
}
