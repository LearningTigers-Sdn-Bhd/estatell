<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTool;
use App\Models\AiRuleLine;
use App\Models\Property;
use App\Services\AiAssistant\AiRuleLineBuilder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Replaces a property's finished AI rule lines with a fresh build of its live rules, in one transaction. Returns false,
 * writing nothing, when the property has no published rules or the build fails; the old lines then stay live.
 * See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class BuildPropertyAiRules
{
    public function __construct(private readonly AiRuleLineBuilder $builder) {}

    public function __invoke(Property $property): bool
    {
        try {
            $lines = $this->builder->forProperty($property);
        } catch (LogicException $exception) {
            report($exception);

            return false;
        }

        if ($lines === null) {
            return false;
        }

        DB::transaction(function () use ($property, $lines): void {
            AiRuleLine::query()->where('property_id', $property->id)->delete();

            foreach ($lines as $line) {
                $saved = AiRuleLine::query()->create([
                    'property_id' => $property->id,
                    'position' => $line['position'],
                    'channel' => $line['channel'],
                    'text' => $line['text'],
                ]);

                $saved->tools()->createMany(array_map(fn (AiTool $tool): array => ['tool' => $tool], $line['tools']));
            }
        });

        return true;
    }
}
