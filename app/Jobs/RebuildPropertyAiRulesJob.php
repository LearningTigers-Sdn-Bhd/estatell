<?php

namespace App\Jobs;

use App\Actions\AiAssistant\BuildPropertyAiRules;
use App\Models\Property;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Rebuilds one property's AI rule lines after its template is published, so the template's locked rules reach it. One
 * job per property, so one failing property does not stop the others. A failed build keeps the old lines.
 * See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
class RebuildPropertyAiRulesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * Waits for the publish transaction, so the job never reads a version that is rolled back.
     */
    public function __construct(public readonly int $propertyId)
    {
        $this->afterCommit();
    }

    public function handle(BuildPropertyAiRules $build): void
    {
        $property = Property::query()->find($this->propertyId);

        if ($property !== null) {
            $build($property);
        }
    }
}
