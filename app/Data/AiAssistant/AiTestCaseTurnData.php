<?php

namespace App\Data\AiAssistant;

use App\Enums\AiTestCheckKind;
use App\Enums\AiTool;
use App\Models\AiTestCaseCheck;
use App\Models\AiTestCaseTurn;
use App\Models\AiTestCheckWord;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/**
 * One guest message of a test case and its checks, as the case page edits them.
 */
class AiTestCaseTurnData extends Data
{
    /**
     * @param  string|null  $judgeRule  The "A good reply…" text.
     * @param  list<string>  $mustUse  Tool values.
     * @param  list<string>  $mustNotUse  Tool values.
     * @param  list<list<string>>  $saysOneOf  One list per thing the reply must say; any of its words counts.
     * @param  list<string>  $neverSays
     */
    public function __construct(
        public string $message = '',
        public ?string $judgeRule = null,
        public array $mustUse = [],
        public array $mustNotUse = [],
        public array $saysOneOf = [],
        public array $neverSays = [],
    ) {}

    public static function fromModel(AiTestCaseTurn $turn): self
    {
        $checks = fn (AiTestCheckKind $kind): Collection => $turn->checks->where('kind', $kind);
        $tools = fn (AiTestCheckKind $kind): array => array_values($checks($kind)->map(fn (AiTestCaseCheck $check): ?string => $check->tool?->value)->filter()->all());
        $words = fn (AiTestCheckKind $kind): array => array_values($checks($kind)->map(fn (AiTestCaseCheck $check): array => array_values($check->words->map(fn (AiTestCheckWord $row): string => $row->word)->all()))->all());

        return new self(
            message: $turn->message,
            judgeRule: $turn->judge_rule,
            mustUse: $tools(AiTestCheckKind::MustUseTool),
            mustNotUse: $tools(AiTestCheckKind::MustNotUseTool),
            saysOneOf: $words(AiTestCheckKind::SaysOneOf),
            neverSays: array_merge(...$words(AiTestCheckKind::NeverSays)),
        );
    }

    /**
     * A message of the test chat, with the tools its reply used as "Must use tool".
     *
     * @param  list<AiTool>  $tools
     */
    public static function fromChat(string $message, array $tools): self
    {
        return new self(message: $message, mustUse: array_values(array_unique(array_map(fn (AiTool $tool): string => $tool->value, $tools))));
    }
}
