<?php

namespace App\Enums;

use App\Models\Property;

/**
 * The built-in cost categories. A property adds its own in Owners › Configuration (`CustomCostCategory`): `property_costs.category` then
 * holds that name.
 */
enum PropertyCostCategory: string
{
    case Cleaning = 'cleaning';
    case Laundry = 'laundry';
    case Electricity = 'electricity';
    case Water = 'water';
    case Internet = 'internet';
    case Service = 'service';
    case CheckIn = 'check_in';
    case CheckOut = 'check_out';
    case Utilities = 'utilities';
    case Maintenance = 'maintenance';
    case Supplies = 'supplies';
    case Insurance = 'insurance';
    case Management = 'management';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cleaning => __('Cleaning'),
            self::Laundry => __('Laundry'),
            self::Electricity => __('Electricity'),
            self::Water => __('Water'),
            self::Internet => __('Internet'),
            self::Service => __('Service'),
            self::CheckIn => __('Check-in'),
            self::CheckOut => __('Check-out'),
            self::Utilities => __('Utilities'),
            self::Maintenance => __('Maintenance'),
            self::Supplies => __('Supplies'),
            self::Insurance => __('Insurance'),
            self::Management => __('Management'),
            self::Other => __('Other'),
        };
    }

    /** The categories a statement always lists, even at 0.00. Any other category appears when it has an amount. */
    public function onEveryStatement(): bool
    {
        return in_array($this, [
            self::Cleaning, self::Laundry, self::Electricity, self::Water,
            self::Internet, self::Service, self::CheckIn, self::CheckOut,
        ], true);
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(
            fn (self $option): array => ['value' => $option->value, 'label' => $option->label()],
            self::cases(),
        );
    }

    /**
     * The built-in categories, `hidden` when the property turned one off.
     *
     * @return list<array{value: string, label: string, hidden: bool}>
     */
    public static function builtInFor(Property $property): array
    {
        $hidden = $property->hiddenCostCategories()->toBase()->pluck('category')->all();

        return array_map(fn (array $option): array => [...$option, 'hidden' => in_array($option['value'], $hidden, true)], self::options());
    }

    /**
     * The built-in categories, the property's own by name, then Other. A hidden one is only there to label the costs that have it.
     *
     * @return list<array{value: string, label: string, hidden: bool}>
     */
    public static function optionsFor(Property $property): array
    {
        $builtIn = self::builtInFor($property);
        $isOther = fn (array $option): bool => $option['value'] === self::Other->value;

        return [
            ...array_values(array_filter($builtIn, fn (array $option): bool => ! $isOther($option))),
            ...array_map(
                fn (string $name): array => ['value' => $name, 'label' => $name, 'hidden' => false],
                array_values($property->customCostCategories()->orderBy('name')->pluck('name')->all()),
            ),
            ...array_values(array_filter($builtIn, $isOther)),
        ];
    }

    public static function isAvailable(Property $property, string $category): bool
    {
        return self::tryFrom($category) !== null || $property->customCostCategories()->where('name', $category)->exists();
    }
}
