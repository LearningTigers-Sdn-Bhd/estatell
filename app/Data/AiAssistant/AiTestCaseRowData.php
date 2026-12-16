<?php

namespace App\Data\AiAssistant;

use App\Models\AiTestCase;
use Spatie\LaravelData\Data;

/**
 * One saved case in the list of the Test cases tab. Needs `result.run` loaded. `result` is null until the case has run.
 */
class AiTestCaseRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $group,
        public string $place,
        public ?AiTestResultData $result,
    ) {}

    public static function fromModel(AiTestCase $case): self
    {
        return new self($case->id, $case->name, $case->group_name, $case->place->testLabel(), $case->result === null ? null : AiTestResultData::fromModel($case->result));
    }
}
