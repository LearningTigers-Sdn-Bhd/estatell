<?php

namespace App\Http\Requests\Reservations;

use App\Enums\BookingSourceType;
use App\Enums\PermissionEnum;
use App\Models\BookingSource;
use App\Models\Reservation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateBookingDetailsRequest extends FormRequest
{
    /**
     * The `can:reservations.manage` route middleware authorizes this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only the shape. `UpdateBookingDetails` checks the locks and that each pick is active and of the property. A field
     * that is not sent is not changed.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'booking_source_id' => ['sometimes', 'required', 'integer'],
            'external_reference' => ['sometimes', 'nullable', 'string', 'max:100'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
            'sales_person_id' => ['sometimes', 'nullable', 'integer'],
            'market_segment_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['booking_source_id.required' => __('Pick a booking source.')];
    }

    /**
     * Without `company.view`, the company and a change to the Company / Travel agent source are refused, as on the
     * booking form.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->user()->can(PermissionEnum::CompanyView->value)) {
                return;
            }

            /** @var Reservation $reservation */
            $reservation = $this->route('reservation');

            $changes = $this->changes();

            if (array_key_exists('company_id', $changes) && $changes['company_id'] !== $reservation->company_id) {
                $validator->errors()->add('company_id', __('You may not change the company.'));
            }

            if ($this->has('booking_source_id')
                && $this->integer('booking_source_id') !== $reservation->booking_source_id
                && BookingSource::query()->where('property_id', $reservation->property_id)->whereKey($this->integer('booking_source_id'))->where('type', BookingSourceType::Company)->exists()) {
                $validator->errors()->add('booking_source_id', __('This booking source is not available. Pick another.'));
            }
        }];
    }

    /**
     * The fields that were sent, empty ones as null.
     *
     * @return array{booking_source_id?: int, external_reference?: string|null, company_id?: int|null, sales_person_id?: int|null, market_segment_id?: int|null}
     */
    public function changes(): array
    {
        $changes = [];

        if ($this->has('booking_source_id')) {
            $changes['booking_source_id'] = $this->integer('booking_source_id');
        }

        if ($this->has('external_reference')) {
            $changes['external_reference'] = $this->input('external_reference');
        }

        foreach (['company_id', 'sales_person_id', 'market_segment_id'] as $field) {
            if ($this->has($field)) {
                $changes[$field] = $this->filled($field) ? $this->integer($field) : null;
            }
        }

        return $changes;
    }
}
