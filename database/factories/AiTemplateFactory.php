<?php

namespace Database\Factories;

use App\Enums\AiTemplateStatus;
use App\Models\AiTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiTemplate>
 */
class AiTemplateFactory extends Factory
{
    /**
     * An Available template.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->unique()->words(2, true),
            'status' => AiTemplateStatus::Available,
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => AiTemplateStatus::Draft]);
    }

    public function retired(): static
    {
        return $this->state(['status' => AiTemplateStatus::Retired]);
    }
}
