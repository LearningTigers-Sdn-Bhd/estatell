<?php

namespace App\Enums;

/**
 * A check on one reply of an AI test case. The tool kinds name a tool; the word kinds have words. The judge rule is not
 * a kind: it is a text on the turn. See docs/35-ai-assistant/08-ai-templates-admin.md#data-model.
 */
enum AiTestCheckKind: string
{
    case MustUseTool = 'must-use-tool';
    case MustNotUseTool = 'must-not-use-tool';
    case SaysOneOf = 'says-one-of';
    case NeverSays = 'never-says';
}
