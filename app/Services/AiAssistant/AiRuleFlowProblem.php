<?php

namespace App\Services\AiAssistant;

use App\Models\AiRuleBlock;
use LogicException;

/**
 * A flow whose blocks are all filled in, but whose arrows cannot become one prompt line. `$problem` is safe to show the
 * admin; `$block` is the block to fix, or null when it is the rule itself.
 */
class AiRuleFlowProblem extends LogicException
{
    public function __construct(string $message, public readonly string $problem, public readonly ?AiRuleBlock $block = null)
    {
        parent::__construct($message);
    }
}
