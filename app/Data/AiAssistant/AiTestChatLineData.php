<?php

namespace App\Data\AiAssistant;

use App\Enums\AiTestLineKind;
use App\Enums\AiTool;
use App\Models\AiTestResultLine;
use Spatie\LaravelData\Data;

/**
 * One line of a played test case: a guest message, a tool, a reply or a check. Only a check has `passed`.
 */
class AiTestChatLineData extends Data
{
    public function __construct(
        public AiTestLineKind $kind,
        public string $text,
        public ?bool $passed,
    ) {}

    /**
     * A tool shows its label, or its stored name when the tool no longer exists.
     */
    public static function fromModel(AiTestResultLine $line): self
    {
        $text = $line->kind === AiTestLineKind::Tool ? (AiTool::tryFrom($line->text)?->label() ?? $line->text) : $line->text;

        return new self($line->kind, $text, $line->passed);
    }
}
