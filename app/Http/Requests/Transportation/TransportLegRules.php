<?php

namespace App\Http\Requests\Transportation;

use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\SetTransportLegs;
use App\Data\Transportation\TransportLegData;
use App\Enums\TransportChargeType;
use App\Enums\TransportMode;
use Illuminate\Validation\Rule;

/**
 * The `legs.{boat|road}.{in|out}` of a new booking (the staff booking form), with the Transport tab's fields. Only the
 * shape is checked here; `SetTransportLeg` checks the route, the departure, the charge type and the time, and refuses
 * with a code. See docs/24-transportation/06-legs.md#booking-form.
 *
 * The staff form may also send `legs.road.{in|out}_parts`: parts 2 on of a transfer in parts, each with a handover note.
 * The portal may not (`$allowsParts` false): guests and agents do not add parts.
 * See docs/24-transportation/11-multi-leg-transfers.md.
 */
class TransportLegRules
{
    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(bool $allowsParts = true): array
    {
        $rules = ['legs' => ['prohibited_if:stay_type,day_use', 'nullable', 'array']];

        foreach (['in', 'out'] as $direction) {
            $parts = "legs.road.{$direction}_parts";
            $rules += $allowsParts ? [
                $parts => ['nullable', 'array', 'max:'.(SetTransportLeg::MAX_PARTS - 1)],
                "{$parts}.*" => ['array'],
                "{$parts}.*.charge_type" => ['required', Rule::enum(TransportChargeType::class)],
                "{$parts}.*.transport_route_id" => ['required', 'integer'],
                "{$parts}.*.time" => ['required', 'date_format:H:i'],
                "{$parts}.*.flight_number" => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'],
                "{$parts}.*.bags" => ['nullable', 'integer', 'min:0', 'max:99'],
                "{$parts}.*.note" => ['nullable', 'string', 'max:200'],
                "{$parts}.*.handover_note" => ['nullable', 'string', 'max:200'],
            ] : [$parts => ['prohibited']];
        }

        foreach (SetTransportLegs::travelOrder() as [$mode, $direction]) {
            $leg = "legs.{$mode->value}.{$direction->value}";
            $road = $mode === TransportMode::Road;

            $rules += [
                $leg => ['nullable', 'array'],
                "{$leg}.charge_type" => ["required_with:{$leg}", Rule::enum(TransportChargeType::class)],
                "{$leg}.transport_route_id" => [...($road ? ["required_with:{$leg}"] : []), 'nullable', 'integer'],
                "{$leg}.transport_departure_id" => $road
                    ? ['prohibited']
                    : ["required_if:{$leg}.charge_type,".TransportChargeType::PerPerson->value, 'nullable', 'integer'],
                "{$leg}.time" => [...($road ? ["required_with:{$leg}"] : []), 'nullable', 'date_format:H:i'],
                "{$leg}.flight_number" => $road ? ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 ]+$/'] : ['prohibited'],
                "{$leg}.bags" => $road ? ['nullable', 'integer', 'min:0', 'max:99'] : ['prohibited'],
                "{$leg}.note" => ['nullable', 'string', 'max:200'],
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        $messages = [];

        foreach (['in', 'out'] as $direction) {
            $road = "legs.road.{$direction}";
            $parts = "legs.road.{$direction}_parts";
            $messages += [
                "{$parts}.*.transport_route_id.required" => __('Pick a route.'),
                "{$parts}.*.time.required" => __('Enter the pick-up time.'),
                "{$parts}.*.flight_number.regex" => __('Use letters and numbers only, such as AK 6231.'),
                "{$parts}.max" => __('A transfer has at most :count parts.', ['count' => SetTransportLeg::MAX_PARTS]),
                "{$road}.transport_route_id.required_with" => __('Pick a route.'),
                "{$road}.time.required_with" => __('Enter the pick-up time.'),
                "{$road}.flight_number.regex" => __('Use letters and numbers only, such as AK 6231.'),
                "legs.boat.{$direction}.transport_departure_id.required_if" => __('Pick a departure.'),
            ];
        }

        return $messages;
    }

    /**
     * The validated legs as input data, in travel order, each transfer's parts after it. A mode outside `$modes` (one the
     * property does not use) is left out.
     *
     * @param  array<array-key, mixed>|null  $legs  The validated `legs`.
     * @param  list<TransportMode>  $modes
     * @return list<TransportLegData>
     */
    public static function inputs(?array $legs, array $modes): array
    {
        $inputs = [];

        foreach (SetTransportLegs::travelOrder() as [$mode, $direction]) {
            $leg = $legs[$mode->value][$direction->value] ?? null;

            if (is_array($leg) && in_array($mode, $modes, true)) {
                $inputs[] = TransportLegData::fromInput($leg, $mode, $direction);

                foreach ($mode === TransportMode::Road ? array_values($legs[$mode->value]["{$direction->value}_parts"] ?? []) : [] as $index => $part) {
                    if (is_array($part)) {
                        $inputs[] = TransportLegData::fromInput([...$part, 'part' => $index + 2], $mode, $direction);
                    }
                }
            }
        }

        return $inputs;
    }
}
