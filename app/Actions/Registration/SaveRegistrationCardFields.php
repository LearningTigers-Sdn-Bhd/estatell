<?php

namespace App\Actions\Registration;

use App\Enums\FieldVisibility;
use App\Enums\RegistrationCardField;
use App\Enums\RegistrationCardFieldGroup;
use App\Enums\RegistrationCardHeader;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\RegistrationCardFieldSetting;
use App\Models\User;
use App\Services\Registration\RegistrationCardFieldRules;
use Illuminate\Support\Facades\DB;

class SaveRegistrationCardFields
{
    public function __construct(private RegistrationCardFieldRules $rules) {}

    /**
     * @param  list<RegistrationCardField>  $order
     */
    private function keepsGroupsTogether(array $order): bool
    {
        $groups = array_map(fn (RegistrationCardFieldGroup $group): string => $group->value, RegistrationCardFieldGroup::cases());
        $previous = -1;

        foreach ($order as $field) {
            $current = array_search($field->group()->value, $groups, true);

            if ($current < $previous) {
                return false;
            }

            $previous = $current;
        }

        return true;
    }

    /**
     * Save the visibility and the order of every registration card field, the header of the card,
     * and the booking sources whose cards print no prices.
     *
     * Returns false, without writing, when a value is not allowed for its field right now,
     * for example Nationality hidden while a tax for foreign guests only is enabled,
     * or when the order moves a field out of its group. The groups keep their fixed order.
     * A save that changes nothing is not logged.
     *
     * @param  array<string, FieldVisibility>  $visibilities  keyed by `RegistrationCardField` value, one entry per field
     * @param  list<RegistrationCardField>  $order  every field once, in card order
     * @param  list<int>|null  $priceHiddenSourceIds  every booking source of the property that hides prices; null leaves them as they are
     */
    public function __invoke(Property $property, User $actor, array $visibilities, array $order, RegistrationCardHeader $header, ?array $priceHiddenSourceIds = null): bool
    {
        if (! $this->keepsGroupsTogether($order)) {
            return false;
        }

        return DB::transaction(function () use ($property, $actor, $visibilities, $order, $header, $priceHiddenSourceIds): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);
            $settings = $property->registrationCardFields()->get()->keyBy(fn (RegistrationCardFieldSetting $setting): string => $setting->field->value);
            $positions = array_flip(array_map(fn (RegistrationCardField $field): string => $field->value, $order));

            foreach (RegistrationCardField::cases() as $field) {
                $visibility = $visibilities[$field->value] ?? null;

                if ($visibility === null || ! $settings->has($field->value) || ! in_array($visibility, $this->rules->allowedFor($property, $field), true)) {
                    return false;
                }
            }

            $before = [];
            $after = [];

            foreach ($settings as $key => $setting) {
                if ($setting->visibility !== $visibilities[$key]) {
                    $before[$key] = $setting->visibility->value;
                    $after[$key] = $visibilities[$key]->value;
                    $setting->update(['visibility' => $visibilities[$key]]);
                }
            }

            $orderBefore = $settings->sortBy('position')->map(fn (RegistrationCardFieldSetting $setting): string => $setting->field->value)->values()->all();

            foreach ($settings as $key => $setting) {
                if ($setting->position !== $positions[$key]) {
                    $setting->update(['position' => $positions[$key]]);
                }
            }

            $headerBefore = $property->settings->registration_card_header;

            if ($headerBefore !== $header) {
                $property->settings->update(['registration_card_header' => $header]);
            }

            $sources = $priceHiddenSourceIds === null ? null : $this->savePriceHiddenSources($property, $priceHiddenSourceIds);

            $orderAfter = array_map(fn (RegistrationCardField $field): string => $field->value, $order);

            if ($after === [] && $orderBefore === $orderAfter && $headerBefore === $header && $sources === null) {
                return true;
            }

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('registration_card_fields.updated')
                ->withProperties([
                    'property_id' => $property->id,
                    'before' => $before,
                    'after' => $after,
                    'order' => $orderBefore === $orderAfter ? null : ['before' => $orderBefore, 'after' => $orderAfter],
                    'header' => $headerBefore === $header ? null : ['before' => $headerBefore->value, 'after' => $header->value],
                    'price_hidden_source_ids' => $sources,
                ])
                ->log('Registration card fields updated');

            return true;
        });
    }

    /**
     * Returns the source ids before and after, or null when nothing changed. Deleted sources keep their value.
     *
     * @param  list<int>  $ids
     * @return array{before: list<int>, after: list<int>}|null
     */
    private function savePriceHiddenSources(Property $property, array $ids): ?array
    {
        $sources = $property->bookingSources()->orderBy('id')->get();
        $hidden = fn (): array => array_values($sources->where('hides_card_prices', true)->map(fn (BookingSource $source): int => $source->id)->all());
        $before = $hidden();

        foreach ($sources as $source) {
            $source->update(['hides_card_prices' => in_array($source->id, $ids, true)]);
        }

        $after = $hidden();

        return $before === $after ? null : ['before' => $before, 'after' => $after];
    }
}
