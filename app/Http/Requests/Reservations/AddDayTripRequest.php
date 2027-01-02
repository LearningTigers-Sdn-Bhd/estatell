<?php

namespace App\Http\Requests\Reservations;

use App\Data\Facilities\TourInputData;
use App\Data\Packages\DayTripInputData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add day trip, from the Trip card: the lodge that sells the tour, the tour, its date and session, the party and an
 * optional changed price. The New trip page sends the same fields for each day trip (`StorePackageBookingRequest`).
 * `AddDayTrip` checks the lodge, the tour, its price and its places.
 */
class AddDayTripRequest extends FormRequest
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
        return self::fieldRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::fieldMessages();
    }

    public function toData(): DayTripInputData
    {
        return self::dayTrip($this->validated());
    }

    /**
     * @param  string  $prefix  "day_trips.*." for the rows of the New trip page.
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function fieldRules(string $prefix = ''): array
    {
        return [
            $prefix.'property_id' => ['required', 'integer'],
            $prefix.'rate_plan_id' => ['required', 'integer'],
            $prefix.'tour_date' => ['required', 'date_format:Y-m-d'],
            $prefix.'starts_at' => ['required', 'date_format:H:i'],
            $prefix.'ends_at' => ['required', 'date_format:H:i', 'after:'.$prefix.'starts_at'],
            $prefix.'adults' => ['required', 'integer', 'between:1,99'],
            $prefix.'child_ages' => ['nullable', 'array', 'max:30'],
            $prefix.'child_ages.*' => ['integer', 'between:0,17'],
            $prefix.'override_total' => ['nullable', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            $prefix.'override_reason' => ['required_with:'.$prefix.'override_total', 'nullable', 'string', 'max:500'],
            $prefix.'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function fieldMessages(string $prefix = ''): array
    {
        return [
            $prefix.'property_id.required' => __('Choose a lodge.'),
            $prefix.'rate_plan_id.required' => __('Choose a tour.'),
            $prefix.'starts_at.required' => __('Choose a session.'),
            $prefix.'override_reason.required_with' => __('Say why the tour price changed.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $fields  Validated with `fieldRules()`.
     */
    public static function dayTrip(array $fields): DayTripInputData
    {
        return new DayTripInputData(
            propertyId: (int) $fields['property_id'],
            tour: new TourInputData(
                ratePlanId: (int) $fields['rate_plan_id'],
                tourDate: (string) $fields['tour_date'],
                startsAt: (string) $fields['starts_at'],
                endsAt: (string) $fields['ends_at'],
                adults: (int) $fields['adults'],
                childAges: array_values(array_map(intval(...), $fields['child_ages'] ?? [])),
                overrideTotal: filled($fields['override_total'] ?? null) ? (string) $fields['override_total'] : null,
                overrideReason: $fields['override_reason'] ?? null,
                notes: $fields['notes'] ?? null,
            ),
        );
    }
}
