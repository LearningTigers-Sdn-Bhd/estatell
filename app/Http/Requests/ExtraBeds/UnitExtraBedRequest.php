<?php

namespace App\Http\Requests\ExtraBeds;

use App\Data\ExtraBeds\NewUnitExtraBedData;
use App\Models\UnitExtraBed;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Assign an extra bed to a room, or change it. Only the shape is checked here; the Actions check the stay and the stock.
 * `sleeper` says who sleeps on it: `none`, `guest` (`unit_guest_id`), or a new guest, `adult` or `child` (`child_age`).
 */
class UnitExtraBedRequest extends FormRequest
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
        $isChange = $this->route('extraBed') instanceof UnitExtraBed;

        return [
            'extra_bed_id' => $isChange ? ['exclude'] : ['required', 'integer'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
            'unit_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'sleeper' => ['required', Rule::in($isChange ? ['none', 'guest'] : ['none', 'guest', 'adult', 'child'])],
            'unit_guest_id' => ['nullable', 'required_if:sleeper,guest', 'integer'],
            'child_age' => ['nullable', 'required_if:sleeper,child', 'integer', 'min:0', 'max:17'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'extra_bed_id.required' => __('Choose a type.'),
            'ends_on.after' => __('The bed must stay at least one night.'),
            'unit_amount.regex' => __('Enter an amount such as 50.00, or 0 for free.'),
            'child_age.required_if' => __('Enter the age of the child.'),
        ];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('starts_on'));
    }

    public function endsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('ends_on'));
    }

    /** An empty price is free. */
    public function unitAmount(): string
    {
        return filled($this->validated('unit_amount')) ? (string) $this->validated('unit_amount') : '0';
    }

    public function unitGuestId(): ?int
    {
        return $this->validated('sleeper') === 'guest' ? (int) $this->validated('unit_guest_id') : null;
    }

    public function toNewBed(): NewUnitExtraBedData
    {
        return new NewUnitExtraBedData(
            extraBedId: (int) $this->validated('extra_bed_id'),
            startsOn: $this->startsOn(),
            endsOn: $this->endsOn(),
            unitAmount: $this->unitAmount(),
            unitGuestId: $this->unitGuestId(),
            addAdult: $this->validated('sleeper') === 'adult',
            addChildAge: $this->validated('sleeper') === 'child' ? (int) $this->validated('child_age') : null,
        );
    }
}
