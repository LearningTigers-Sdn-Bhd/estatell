<?php

namespace App\Http\Requests\Reservations;

use App\Models\Property;
use App\Models\ReservationUnit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The Swap room form's preview: the other unit, once one is picked.
 */
class SwapUnitPreviewRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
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
            'other_unit_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * The picked unit of this property, or null when it is not one of its own.
     */
    public function other(Property $property): ?ReservationUnit
    {
        return $this->filled('other_unit_id')
            ? ReservationUnit::query()->where('property_id', $property->id)->find($this->integer('other_unit_id'))
            : null;
    }
}
