<?php

namespace App\Services\Channels\Channex;

/**
 * Builds the Channel API payloads from an adapter descriptor (`GET /channels/adapter`). It holds no state.
 */
class ChannexChannelMapper
{
    /**
     * The params that make Channex email the property for each booking. We never turn it on: estatell sends its own
     * booking emails, so the Connect form leaves these out and every payload sends them off.
     *
     * @var list<string>
     */
    public const BOOKING_EMAIL_PARAMS = ['send_email_notifications', 'email'];

    /**
     * The connection settings Channex takes: one value per visible adapter param. Hidden params are Channex's own, a
     * param a rule hides is dropped, a value left empty falls back to the adapter default, and a select keeps only
     * one of its options. Booking emails are always off.
     *
     * @param  array<string, mixed>  $adapter
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function settings(array $adapter, array $input): array
    {
        $params = $adapter['params'] ?? [];
        $values = [];

        foreach ($params as $name => $param) {
            if (($param['type'] ?? null) === 'hidden') {
                continue;
            }

            $value = $name === 'send_email_notifications' ? false : $this->value($param, $input[$name] ?? null);

            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        return array_filter($values, fn (mixed $value, string $name): bool => ! $this->isHidden($params[$name], $values), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The params that hold a key or password of the OTA.
     *
     * @param  array<string, mixed>  $adapter
     * @return list<string>
     */
    public function secretNames(array $adapter): array
    {
        return array_keys(array_filter($adapter['params'] ?? [], fn (array $param): bool => ($param['type'] ?? null) === 'password'));
    }

    /**
     * The body of `POST /channels`, and of `PUT /channels/{id}` with `rate_plans` added. The channel starts disabled
     * with no rate mapping. Booking emails are sent off, so a connection that had them on stops at its next update.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function createPayload(string $adapterCode, string $title, string $groupId, string $externalPropertyId, array $settings): array
    {
        return [
            'channel' => $adapterCode,
            'group_id' => $groupId,
            'title' => $title,
            'properties' => [$externalPropertyId],
            'settings' => $this->withoutBookingEmails($settings),
        ];
    }

    /**
     * The settings with booking emails off. An adapter without that param is left as it is.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function withoutBookingEmails(array $settings): array
    {
        if (! array_key_exists('send_email_notifications', $settings)) {
            return $settings;
        }

        unset($settings['email']);

        return [...$settings, 'send_email_notifications' => false];
    }

    /**
     * @param  array<string, mixed>  $param
     */
    private function value(array $param, mixed $input): string|bool|int|null
    {
        $value = $input === null || $input === '' ? ($param['default'] ?? null) : $input;

        if ($value === null) {
            return null;
        }

        return match ($param['type'] ?? 'string') {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer', 'number' => is_numeric($value) ? (int) $value : null,
            'select', 'switch' => in_array($value, $param['options'] ?? [], true) ? $value : ($param['default'] ?? null),
            default => trim((string) $value) === '' ? null : trim((string) $value),
        };
    }

    /**
     * A rule `{apply: hidden, when: false, influence_field: x}` hides the param while field x equals `when`.
     *
     * @param  array<string, mixed>  $param
     * @param  array<string, mixed>  $values
     */
    private function isHidden(array $param, array $values): bool
    {
        foreach ($param['rules'] ?? [] as $rule) {
            if (($rule['apply'] ?? null) === 'hidden' && ($values[$rule['influence_field'] ?? ''] ?? null) === ($rule['when'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One `rate_plans` entry: an occupancy of a Channex rate plan mapped to an OTA room and rate. `room` and `rate` are
     * the OTA's own arrays from the mapping details, so the codes keep their type. Only the params the adapter lists
     * in `rate_params` are sent. An adapter that lists `room_id` (Hotelbeds) takes the room alone.
     *
     * @param  array<string, mixed>  $adapter
     * @param  array<string, mixed>  $room
     * @param  array<string, mixed>  $rate
     * @return array{rate_plan_id: string, settings: array<string, mixed>}
     */
    public function rateMapping(array $adapter, string $externalRatePlanId, array $room, array $rate, int $occupancy, bool $isPrimary, ?string $rateType, string $pricingType): array
    {
        $params = $adapter['rate_params'] ?? [];

        if (array_key_exists('room_id', $params)) {
            return ['rate_plan_id' => $externalRatePlanId, 'settings' => ['room_id' => $room['id']]];
        }

        $settings = ['room_type_code' => $room['id'], 'rate_plan_code' => $rate['id'], 'occupancy' => $occupancy];

        $optional = [
            'pricing_type' => $rate['pricing'] ?? $pricingType,
            'primary_occ' => $isPrimary,
            'readonly' => (bool) ($rate['readonly'] ?? false),
            'type' => $rateType,
        ];

        foreach ($optional as $name => $value) {
            if (array_key_exists($name, $params) && $value !== null && $value !== '') {
                $settings[$name] = $value;
            }
        }

        return ['rate_plan_id' => $externalRatePlanId, 'settings' => $settings];
    }
}
