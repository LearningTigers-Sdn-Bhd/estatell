<?php

namespace Database\Factories;

use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRuleVersion>
 */
class AiRuleVersionFactory extends Factory
{
    /**
     * A draft of a template's rules.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ai_template_id' => AiTemplate::factory(),
            'property_id' => null,
            'number' => null,
            'based_on_version_id' => null,
            'published_at' => null,
            'published_by_user_id' => null,
        ];
    }

    public function forTemplate(?AiTemplate $template = null): static
    {
        return $this->state([
            'ai_template_id' => $template === null ? AiTemplate::factory() : $template->id,
            'property_id' => null,
        ]);
    }

    /**
     * A property's version, based on the given template version when one is passed.
     */
    public function forProperty(?Property $property = null, ?AiRuleVersion $basedOn = null): static
    {
        return $this->state([
            'ai_template_id' => null,
            'property_id' => $property === null ? Property::factory() : $property->id,
            'based_on_version_id' => $basedOn?->id,
        ]);
    }

    public function draft(): static
    {
        return $this->state(['number' => null, 'published_at' => null]);
    }

    /**
     * Published as the next number for its template or property, unless a number is given.
     */
    public function published(?int $number = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'number' => $number ?? $this->nextNumber($attributes),
            'published_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function nextNumber(array $attributes): int
    {
        $query = AiRuleVersion::query();

        if (is_int($attributes['property_id'] ?? null)) {
            $query->where('property_id', $attributes['property_id']);
        } elseif (is_int($attributes['ai_template_id'] ?? null)) {
            $query->where('ai_template_id', $attributes['ai_template_id']);
        } else {
            return 1;
        }

        return ((int) $query->max('number')) + 1;
    }
}
