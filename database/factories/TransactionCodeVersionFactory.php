<?php

namespace Database\Factories;

use App\Models\TransactionCode;
use App\Models\TransactionCodeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransactionCodeVersion>
 */
class TransactionCodeVersionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transaction_code_id' => TransactionCode::factory(),
            'property_id' => fn (array $attributes): int => TransactionCode::query()->findOrFail((int) $attributes['transaction_code_id'])->property_id,
            'code' => fake()->unique()->bothify('CODE_####'),
            'name' => fake()->words(2, true),
            'effective_from' => '2026-10-14',
            'changed_by_id' => null,
        ];
    }
}
