<?php

namespace App\Data\AiAssistant;

use Spatie\LaravelData\Data;

/**
 * View chat: what a test case did on its last run. See docs/35-ai-assistant/08-ai-templates-admin.md#view-chat.
 */
class AiTestChatData extends Data
{
    /**
     * @param  bool  $isPlainText  Whether the guest gets the replies as plain text, as on WhatsApp.
     * @param  string  $ranAt  ISO time the run started.
     * @param  list<AiTestChatRunData>  $runs  Empty when the test stopped before its first message.
     */
    public function __construct(
        public string $name,
        public string $place,
        public bool $isPlainText,
        public string $ranAt,
        public AiTestResultData $result,
        public array $runs,
    ) {}
}
