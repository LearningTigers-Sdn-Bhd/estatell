<?php

namespace Database\Factories;

use App\Enums\NotificationFeature;
use App\Models\HiddenNotificationFeature;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HiddenNotificationFeature>
 */
class HiddenNotificationFeatureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'feature' => NotificationFeature::NightAudit,
        ];
    }
}
