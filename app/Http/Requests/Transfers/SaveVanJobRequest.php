<?php

namespace App\Http\Requests\Transfers;

use App\Enums\RunJobType;
use App\Models\Property;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Add or change a van job on the Transfers page. The note is required for Other. A van or driver typed into a picker
 * comes as a name (`transfer_vehicle_name`, `transfer_driver_name`). Whether the job belongs to the property is a 404 in
 * the controller; whether a van or driver can be picked is the Action's refusal. The route checks `transfers` and
 * `reservations.manage`.
 */
class SaveVanJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'transfer_vehicle_id' => filled($this->input('transfer_vehicle_id')) ? $this->input('transfer_vehicle_id') : null,
            'transfer_driver_id' => filled($this->input('transfer_driver_id')) ? $this->input('transfer_driver_id') : null,
            'transfer_vehicle_name' => filled($this->input('transfer_vehicle_name')) ? trim((string) $this->input('transfer_vehicle_name')) : null,
            'transfer_driver_name' => filled($this->input('transfer_driver_name')) ? trim((string) $this->input('transfer_driver_name')) : null,
            'note' => filled($this->input('note')) ? $this->input('note') : null,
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
            'transfer_vehicle_id' => ['nullable', 'integer'],
            'transfer_driver_id' => ['nullable', 'integer'],
            'transfer_vehicle_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_vehicle_id'],
            'transfer_driver_name' => ['nullable', 'string', 'max:60', 'prohibits:transfer_driver_id'],
            'transfer_vehicle_registration' => ['nullable', 'string', 'max:30'],
            'transfer_vehicle_seats' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'transfer_driver_phone' => ['nullable', 'string', 'max:30', (new Phone)->country($property->country_code ?? 'MY')->international()],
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

    public function vehicleSeats(): ?int
    {
        return filled($this->validated('transfer_vehicle_seats')) ? (int) $this->validated('transfer_vehicle_seats') : null;
    }

    public function jobDate(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', (string) $this->validated('date'))->startOfDay();
    }

    public function jobType(): RunJobType
    {
        return RunJobType::from((string) $this->validated('job_type'));
    }

    public function vehicleId(): ?int
    {
        return $this->validated('transfer_vehicle_id') === null ? null : (int) $this->validated('transfer_vehicle_id');
    }

    public function driverId(): ?int
    {
        return $this->validated('transfer_driver_id') === null ? null : (int) $this->validated('transfer_driver_id');
    }
}
