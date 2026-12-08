<?php

namespace Database\Factories;

use App\Enums\BuiltinReservationView;
use App\Enums\RemarkKind;
use App\Enums\ReservationGrouping;
use App\Enums\ReservationViewIcon;
use App\Enums\ReservationViewRule;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\ReservationView;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A custom view of the All rule from the business date, open-ended.
 *
 * @extends Factory<ReservationView>
 */
class ReservationViewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'builtin_key' => null,
            'name' => fake()->words(2, true),
            'icon' => ReservationViewIcon::CalendarDays,
            'position' => 10,
            'is_hidden' => false,
            'rule' => ReservationViewRule::All,
            'date_offset_days' => 0,
            'date_span_days' => null,
            'shows_everyone' => false,
            'sort' => 'arrival',
            'group_by' => ReservationGrouping::None,
        ];
    }

    /**
     * The stored row of a built-in view, with its code values.
     */
    public function builtin(BuiltinReservationView $builtin): static
    {
        return $this->state([
            'builtin_key' => $builtin,
            'name' => $builtin->label(),
            'icon' => $builtin->icon(),
            'position' => array_search($builtin, BuiltinReservationView::cases(), true),
            'rule' => $builtin->rule(),
        ])->withRemarks(...$builtin->remarkKinds());
    }

    public function withRemarks(RemarkKind ...$kinds): static
    {
        return $this->afterCreating(fn (ReservationView $view) => $view->remarkKinds()->createMany(array_map(
            fn (RemarkKind $kind): array => ['kind' => $kind],
            array_values($kinds),
        )));
    }

    public function withSources(BookingSource ...$sources): static
    {
        return $this->afterCreating(fn (ReservationView $view) => $view->bookingSources()->attach(array_column($sources, 'id')));
    }

    public function hidden(): static
    {
        return $this->state(['is_hidden' => true]);
    }
}
