<?php

namespace App\Http\Requests\Reservations;

use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewIcon;
use App\Enums\ReservationViewRule;
use App\Models\Property;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationViews;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Renames (name and icon) or edits (every value) a reservations list view. Each key is optional, so Rename sends only
 * the name and icon. `date_offset_days` null is all dates; `date_span_days` null is open-ended. See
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
            'rule' => ['sometimes', 'required', Rule::enum(ReservationViewRule::class)],
            'statuses' => ['sometimes', 'array'],
            'statuses.*' => ['distinct', Rule::enum(ReservationStatus::class)],
            'booking_source_id' => ['sometimes', 'nullable', 'integer', Rule::exists('booking_sources', 'id')->where('property_id', $property->id)],
            'remark_kind' => ['sometimes', 'nullable', Rule::enum(RemarkKind::class)],
            'shows_everyone' => ['sometimes', 'boolean'],
            'date_offset_days' => ['sometimes', 'nullable', 'integer', 'between:-365,365'],
            'date_span_days' => ['sometimes', 'nullable', 'integer', 'between:1,366'],
            'sort' => ['sometimes', 'required', 'string', Rule::in(array_merge(ReservationDirectory::sortNames(), array_map(fn (string $name): string => '-'.$name, ReservationDirectory::sortNames())))],
        ];
    }

    /**
     * The validated values, with enums for the rule, icon, remark kind and statuses.
     *
     * @return array{name?: string, icon?: ReservationViewIcon, rule?: ReservationViewRule, statuses?: list<ReservationStatus>, booking_source_id?: ?int, remark_kind?: ?RemarkKind, shows_everyone?: bool, date_offset_days?: ?int, date_span_days?: ?int, sort?: string}
     */
    public function viewAttributes(): array
    {
        $values = $this->validated();

        foreach (['icon' => ReservationViewIcon::class, 'rule' => ReservationViewRule::class, 'remark_kind' => RemarkKind::class] as $key => $enum) {
            if (array_key_exists($key, $values)) {
                $values[$key] = $values[$key] === null ? null : $enum::from($values[$key]);
            }
        }

        if (array_key_exists('statuses', $values)) {
            $values['statuses'] = array_values(array_map(fn (string $status): ReservationStatus => ReservationStatus::from($status), $values['statuses']));
        }

        foreach (['booking_source_id', 'date_offset_days', 'date_span_days'] as $key) {
            if (array_key_exists($key, $values) && $values[$key] !== null) {
                $values[$key] = (int) $values[$key];
            }
        }

        if (array_key_exists('shows_everyone', $values)) {
            $values['shows_everyone'] = (bool) $values['shows_everyone'];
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
