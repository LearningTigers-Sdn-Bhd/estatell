<?php

namespace App\Actions\AiAssistant;

use App\Enums\AiTool;
use App\Models\AiRuleLine;
use App\Models\AiRuleVersion;
use App\Models\Property;
use App\Services\AiAssistant\AiRuleLineBuilder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Replaces a property's finished AI rule lines with a fresh build of its live rules, in one transaction. The property is
 * locked before its rules are read, so two builds at once run one after the other and the last one wins. Returns false,
 * writing no lines, when the property has no published rules or the build fails; the old lines then stay live. A failed
 * build marks the live version `build_failed_at` ("Rules not updated"); a build that works clears it.
 * See docs/35-ai-assistant/07-ai-templates.md#building-the-lines.
 */
class BuildPropertyAiRules
{
    public function __construct(private readonly AiRuleLineBuilder $builder) {}

    public function __invoke(Property $property): bool
    {
        return DB::transaction(function () use ($property): bool {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            try {
                $lines = $this->builder->forProperty($property);
            } catch (LogicException $exception) {
                report($exception);
                $this->builder->livePropertyVersion($property)?->update(['build_failed_at' => now()]);

                return false;
            }

            if ($lines === null) {
                return false;
            }

            AiRuleVersion::query()->where('property_id', $property->id)->whereNotNull('build_failed_at')->update(['build_failed_at' => null]);

            AiRuleLine::query()->where('property_id', $property->id)->delete();

            foreach ($lines as $line) {
                $saved = AiRuleLine::query()->create([
                    'property_id' => $property->id,
                    'position' => $line['position'],
                    'text' => $line['text'],
                ]);

                $saved->tools()->createMany(array_map(fn (AiTool $tool): array => ['tool' => $tool], $line['tools']));
            }

            return true;
        });
    }
}
