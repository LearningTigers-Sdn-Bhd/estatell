<?php

namespace App\Http\Requests\Boats;

use App\Data\Boats\SailingData;
use App\Enums\RunJobType;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Add or change a boat job on the Boat Trips board. The note is required for Other. Whether the job belongs to the
 * property is a 404 in the controller; whether a boat or crew member can be picked is the Action's refusal. A boat or
 * person typed into a picker comes as a name (`boat_name`, `in_charge_name`, `assistant_names`). The route
 * checks `boats` and `reservations.manage`.
 */
class SaveBoatJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'boat_id' => filled($this->input('boat_id')) ? $this->input('boat_id') : null,
            'in_charge_id' => filled($this->input('in_charge_id')) ? $this->input('in_charge_id') : null,
            'note' => filled($this->input('note')) ? $this->input('note') : null,
            'assistant_ids' => array_values(array_filter((array) $this->input('assistant_ids', []), filled(...))),
            'boat_name' => filled($this->input('boat_name')) ? trim((string) $this->input('boat_name')) : null,
            'in_charge_name' => filled($this->input('in_charge_name')) ? trim((string) $this->input('in_charge_name')) : null,
            'assistant_names' => array_values(array_filter(array_map(fn (mixed $name): string => trim((string) $name), (array) $this->input('assistant_names', [])), filled(...))),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'job_type' => ['required', Rule::enum(RunJobType::class)],
            'leaves_at' => ['required', 'date_format:H:i'],
            'boat_id' => ['nullable', 'integer'],
            'in_charge_id' => ['nullable', 'integer'],
            'assistant_ids' => ['present', 'array', 'max:20'],
            'assistant_ids.*' => ['integer'],
            'boat_name' => ['nullable', 'string', 'max:60', 'prohibits:boat_id'],
            'boat_registration' => ['nullable', 'string', 'max:30'],
            'boat_seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'in_charge_name' => ['nullable', 'string', 'max:60', 'prohibits:in_charge_id'],
            'in_charge_phone' => ['nullable', 'string', 'max:30', (new Phone)->country($property->country_code ?? 'MY')->international()],
            'assistant_names' => ['array', 'max:20'],
            'assistant_names.*' => ['string', 'max:60'],
            'note' => ['nullable', 'string', 'max:500', Rule::requiredIf($this->input('job_type') === RunJobType::Other->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required' => __('Say what the job is.')];
    }

    public function jobDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('date'))->startOfDay();
    }

    public function jobType(): RunJobType
    {
        return RunJobType::from((string) $this->validated('job_type'));
    }

    public function crew(): SailingData
    {
        return new SailingData(
            boatId: $this->validated('boat_id') === null ? null : (int) $this->validated('boat_id'),
            inChargeId: $this->validated('in_charge_id') === null ? null : (int) $this->validated('in_charge_id'),
            assistantIds: array_values(array_map(intval(...), $this->validated('assistant_ids'))),
            boatName: $this->validated('boat_name'),
            boatRegistration: filled($this->validated('boat_registration')) ? trim((string) $this->validated('boat_registration')) : null,
            boatSeats: filled($this->validated('boat_seats')) ? (int) $this->validated('boat_seats') : null,
            inChargeName: $this->validated('in_charge_name'),
            inChargePhone: $this->validated('in_charge_phone'),
            assistantNames: array_values($this->validated('assistant_names', [])),
        );
    }
}
