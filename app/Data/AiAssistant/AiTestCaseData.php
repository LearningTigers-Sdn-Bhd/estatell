<?php

namespace App\Data\AiAssistant;

use App\Enums\AiPlace;
use App\Models\AiTestCase;
use App\Models\AiTestCaseTurn;
use Spatie\LaravelData\Data;

/**
 * One test case as the case page edits it. See docs/35-ai-assistant/08-ai-templates-admin.md#case-page.
 */
class AiTestCaseData extends Data
{
    /**
     * @param  int|null  $id  Null for a case that is not saved yet.
     * @param  string|null  $updatedAt  A save sends it back, so it can refuse when someone else saved first.
     * @param  list<AiTestCaseTurnData>  $turns
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $group,
        public string $place,
        public bool $teenAgeGroup,
        public ?int $maxQuoteRooms,
        public ?string $updatedAt,
        public array $turns,
    ) {}

    /**
     * Needs `turns.checks.words` loaded.
     */
    public static function fromModel(AiTestCase $case): self
    {
        return new self(
            id: $case->id,
            name: $case->name,
            group: $case->group_name,
            place: $case->place->value,
            teenAgeGroup: $case->teen_age_group,
            maxQuoteRooms: $case->max_quote_rooms,
            updatedAt: $case->updated_at?->toIso8601String(),
            turns: array_values($case->turns->map(fn (AiTestCaseTurn $turn): AiTestCaseTurnData => AiTestCaseTurnData::fromModel($turn))->all()),
        );
    }

    /**
     * A case that is not saved yet, filled in from a test chat or with one empty message.
     *
     * @param  list<AiTestCaseTurnData>  $turns
     */
    public static function unsaved(AiPlace $place, array $turns): self
    {
        return new self(null, '', '', $place->value, false, null, null, $turns === [] ? [new AiTestCaseTurnData] : $turns);
    }
}
