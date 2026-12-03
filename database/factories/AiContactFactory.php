<?php

namespace Database\Factories;

use App\Enums\AiChannel;
use App\Models\AiContact;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AiContact>
 */
class AiContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'channel' => AiChannel::WhatsApp,
            'external_ref_hash' => hash('sha256', Str::random(40)),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
