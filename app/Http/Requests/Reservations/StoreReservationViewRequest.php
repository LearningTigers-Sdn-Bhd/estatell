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
 * Saves the screen as a reservations list view: a name and an icon, with the list's `filter[...]` and `sort`, which
 * `ReservationDirectory::filters()` reads like the list. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
 */
class StoreReservationViewRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40', $this->uniqueName()],
            'icon' => ['required', Rule::enum(ReservationViewIcon::class)],
        ];
    }

    private function uniqueName(): Closure
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            if (app(ReservationViews::class)->nameTaken($property, (string) $value)) {
                $fail(__('Another view already uses this name.'));
            }
        };
    }
}
