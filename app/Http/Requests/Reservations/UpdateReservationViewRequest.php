<?php

namespace App\Http\Requests\Reservations;

use App\Enums\ReservationViewIcon;
use App\Models\Property;
use App\Services\Reservations\ReservationViews;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Renames a reservations list view: its name and icon, each optional. The other values are saved from the screen. See
 * docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class UpdateReservationViewRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => trim((string) $this->input('name'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $property = $this->property();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:40', $this->uniqueName($property)],
            'icon' => ['sometimes', 'required', Rule::enum(ReservationViewIcon::class)],
        ];
    }

    /**
     * @return array{name?: string, icon?: ReservationViewIcon}
     */
    public function viewAttributes(): array
    {
        $values = $this->validated();

        if (isset($values['icon'])) {
            $values['icon'] = ReservationViewIcon::from($values['icon']);
        }

        return $values;
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }

    private function uniqueName(Property $property): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            $views = app(ReservationViews::class);
            $current = $views->find($property, (string) $this->route('viewKey'));

            if ($views->nameTaken($property, (string) $value, $current)) {
                $fail(__('Another view already uses this name.'));
            }
        };
    }
}
