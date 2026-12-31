<?php

namespace App\Http\Requests\Facilities;

use App\Data\Facilities\TourInputData;
use App\Models\Property;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Book tour Sheet: a day package on an event or a reservation, its date and session times, the party and, on a
 * reservation, Charge to. `BookTour` checks the package, its price and its places. See
 * docs/09-packages/05-day-packages.md#book-a-tour.
 */
class TourRequest extends FormRequest
{
    use TourPartyMessages;

    /**
     * The `can:facilities.book` route middleware authorizes this request.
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
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'event_id' => ['required_without:reservation_id', 'prohibits:reservation_id', 'nullable', 'integer', Rule::exists('events', 'id')->where('property_id', $property->id)],
            'reservation_id' => ['required_without:event_id', 'nullable', 'integer', Rule::exists('reservations', 'id')->where('property_id', $property->id)],
            'rate_plan_id' => ['required', 'integer'],
            'tour_date' => ['required', 'date_format:Y-m-d'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'adults' => ['required', 'integer', 'between:1,99'],
            'child_ages' => ['nullable', 'array', 'max:30'],
            'child_ages.*' => ['integer', 'between:0,17'],
            'charge_to' => [Rule::requiredIf($this->filled('reservation_id')), 'nullable', 'string', 'regex:/^[fu]\d+$/'],
            'override_total' => ['nullable', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999999.99'],
            'override_reason' => ['required_with:override_total', 'nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->partyMessages(),
            'rate_plan_id.required' => __('Choose a tour.'),
            'starts_at.required' => __('Choose a session.'),
            'charge_to.required' => __('Choose the folio to charge.'),
            'override_reason.required_with' => __('Say why the tour price changed.'),
        ];
    }

    public function toInputData(): TourInputData
    {
        return new TourInputData(
            ratePlanId: $this->integer('rate_plan_id'),
            tourDate: (string) $this->validated('tour_date'),
            startsAt: (string) $this->validated('starts_at'),
            endsAt: (string) $this->validated('ends_at'),
            adults: $this->integer('adults'),
            childAges: array_values(array_map(intval(...), $this->validated('child_ages') ?? [])),
            chargeTo: $this->validated('charge_to'),
            overrideTotal: $this->filled('override_total') ? (string) $this->validated('override_total') : null,
            overrideReason: $this->validated('override_reason'),
            notes: $this->validated('notes'),
        );
    }
}
