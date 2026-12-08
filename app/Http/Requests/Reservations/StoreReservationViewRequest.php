<?php

namespace App\Http\Requests\Reservations;

use App\Enums\ReservationViewIcon;
use App\Models\BookingSource;
use App\Models\Property;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViews;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Saves the screen as a reservations list view: a name and an icon, with the list's `filter[...]` and `sort`, which
 * `ReservationDirectory::filters()` reads like the list. A screen a view cannot keep is refused on `start_from`. See docs/12-reservations/18-list-views.md#phase-3-saved-views.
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

    /**
     * A view's dates count from a start, so a screen with only an end date cannot be saved. The source must be one of the
     * property's.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $property = $this->property();
            $filters = app(ReservationDirectory::class)->filters($property, $this);

            if ($filters->rule->movement() === null && $filters->stayFrom === null && $filters->stayTo !== null) {
                $validator->errors()->add('start_from', __('Pick a start date on the list first. A view cannot have only an end date.'));
            }

            if ($filters->source !== null && ! BookingSource::query()->where('property_id', $property->id)->whereKey($filters->source)->exists()) {
                $validator->errors()->add('start_from', __('The source on screen no longer exists. Pick another one first.'));
            }
        }];
    }

    private function property(): Property
    {
        $property = $this->route('property');

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }

    private function uniqueName(): Closure
    {
        $property = $this->property();

        return function (string $attribute, mixed $value, Closure $fail) use ($property): void {
            if (app(ReservationViews::class)->nameTaken($property, (string) $value)) {
                $fail(__('Another view already uses this name.'));
            }
        };
    }
}
