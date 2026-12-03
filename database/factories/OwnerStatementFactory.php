<?php

namespace Database\Factories;

use App\Enums\OwnerRevenueBase;
use App\Enums\OwnerStatementStatus;
use App\Models\OwnerStatement;
use App\Models\UnitOwner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OwnerStatement> */
class OwnerStatementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'unit_owner_id' => UnitOwner::factory(),
            'property_id' => fn (array $attributes): int => (int) UnitOwner::query()->whereKey($attributes['unit_owner_id'])->value('property_id'),
            'month' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
            'revision' => 1,
            'status' => OwnerStatementStatus::Issued,
            'revenue_base' => OwnerRevenueBase::BeforeOta,
            'total_revenue' => '4000.00',
            'total_costs' => '230.00',
            'total_net' => '3770.00',
            'owner_amount' => '2639.00',
            'operator_amount' => '1131.00',
            'currency' => 'MYR',
            'issued_at' => now(),
            'snapshot' => $this->snapshot(...),
        ];
    }

    public function superseded(): static
    {
        return $this->state(['status' => OwnerStatementStatus::Superseded, 'superseded_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function snapshot(array $attributes): array
    {
        $owner = UnitOwner::query()->with('property')->where('property_id', $attributes['property_id'])->whereKey($attributes['unit_owner_id'])->firstOrFail();
        $month = CarbonImmutable::parse($attributes['month']);
        $totals = [
            'revenue' => $attributes['total_revenue'],
            'costs' => $attributes['total_costs'],
            'net' => $attributes['total_net'],
            'owner_amount' => $attributes['owner_amount'],
        ];

        return [
            'version' => 1,
            'property' => ['name' => $owner->property->name, 'code' => $owner->property->code],
            'owner' => ['name' => $owner->name, 'kind' => $owner->kind->value],
            'month' => $month->toDateString(),
            'currency' => $attributes['currency'],
            'revenue_base' => $attributes['revenue_base'] instanceof OwnerRevenueBase
                ? $attributes['revenue_base']->value
                : $attributes['revenue_base'],
            'lines' => [[
                'room_number' => 'A-1',
                'room_type' => '2BR Suite',
                'owned_from' => $month->toDateString(),
                'owned_to' => $month->endOfMonth()->toDateString(),
                'nights' => 20,
                'revenue' => $totals['revenue'],
                'costs' => [
                    ['name' => 'Cleaning supplies', 'category' => 'supplies', 'amount' => '30.00'],
                    ['name' => 'Utilities', 'category' => 'utilities', 'amount' => '200.00'],
                ],
                'costs_total' => $totals['costs'],
                'net' => $totals['net'],
                'share_percent' => '70.00',
                'owner_amount' => $totals['owner_amount'],
            ]],
            'totals' => $totals,
        ];
    }
}
