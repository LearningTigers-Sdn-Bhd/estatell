<?php

namespace App\Data\Rates;

use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\LaravelData\Data;

/** One line of the history of the market calendars, for admins only: it names support staff. */
class MarketHistoryRowData extends Data
{
    private const array FIELDS = ['name', 'calendar', 'dates', 'states', 'city', 'may_change', 'reminds_hotels'];

    /**
     * @param  string  $action  `created`, `updated`, `deleted`, `shown` or `hidden`
     * @param  list<array{label: string, from: string|null, to: string}>  $details  `from` is set on a change only.
     */
    public function __construct(
        public int $id,
        public string $createdAt,
        public string $causerName,
        public ?string $causerEmail,
        /** Null for a change that every property sees. */
        public ?string $property,
        public ?string $propertyCode,
        public string $action,
        public bool $isCalendar,
        public string $name,
        public array $details,
    ) {}

    public static function fromModel(Activity $activity, ?Property $property): self
    {
        $values = $activity->properties?->all() ?? [];
        $causer = $activity->causer;
        [$kind, $action] = explode('.', (string) $activity->event);

        return new self(
            id: $activity->id,
            createdAt: $activity->created_at->toIso8601String(),
            causerName: $causer instanceof User ? $causer->name : __('Deleted user'),
            causerEmail: $causer instanceof User ? $causer->email : null,
            property: ($values['property_id'] ?? null) === null ? null : ($property->name ?? __('Deleted property')),
            propertyCode: $property?->code,
            action: $action,
            isCalendar: $kind === 'market_calendar',
            name: $values['name'] ?? '',
            details: self::details($action, $values),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<array{label: string, from: string|null, to: string}>
     */
    private static function details(string $action, array $values): array
    {
        $old = $values['old'] ?? null;
        $details = [];

        foreach (self::FIELDS as $field) {
            // A property's own date has no states: it always counts for that property only.
            if ($field === 'states' && ($values['property_id'] ?? null) !== null) {
                continue;
            }

            $to = self::text($field, $values);
            $from = $old === null ? null : self::text($field, $old);

            // A change lists what is different. Anything else lists what is filled in, without the name in its own column.
            if ($old === null ? $to === null || $field === 'name' || ($values[$field] ?? null) === false : $to === $from) {
                continue;
            }

            $details[] = [
                'label' => self::label($field),
                'from' => $old === null ? null : ($from ?? __('Empty')),
                'to' => $to ?? __('Empty'),
            ];
        }

        if ($action === 'deleted' && isset($values['dates'])) {
            $details[] = ['label' => __('Dates deleted with it'), 'from' => null, 'to' => (string) $values['dates']];
        }

        return $details;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function text(string $field, array $values): ?string
    {
        if ($field === 'dates') {
            if (! isset($values['starts_on'])) {
                return null;
            }

            $days = array_unique([$values['starts_on'], $values['ends_on'] ?? $values['starts_on']]);

            return implode(' – ', array_map(fn (string $day): string => Date::parse($day)->format('j M Y'), $days));
        }

        if (! array_key_exists($field, $values)) {
            return null;
        }

        $value = $values[$field];

        return match ($field) {
            'may_change' => $value ? __('Yes') : __('No'),
            'reminds_hotels' => $value ? __('On') : __('Off'),
            'states' => $value === [] ? __('Everywhere') : implode(', ', $value),
            default => $value,
        };
    }

    private static function label(string $field): string
    {
        return match ($field) {
            'reminds_hotels' => __('Reminders'),
            'may_change' => __('Date may change'),
            default => __(Str::ucfirst($field)),
        };
    }
}
