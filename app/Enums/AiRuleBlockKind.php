<?php

namespace App\Enums;

/**
 * One kind of box on the AI template canvas. A rule starts at its trigger (`AiRuleTrigger`), not at a block. See
 * docs/35-ai-assistant/07-ai-templates.md#blocks.
 */
enum AiRuleBlockKind: string
{
    case Step = 'step';
    case Need = 'need';
    case If = 'if';
    case Tool = 'tool';
    case Merge = 'merge';

    public function label(): string
    {
        return match ($this) {
            self::Step => __('Step'),
            self::Need => __('Need'),
            self::If => __('If'),
            self::Tool => __('Tool'),
            self::Merge => __('Merge'),
        };
    }

    /**
     * The exits an arrow may leave this block from. A TOOL's narrow to its tool's once one is picked. See
     * docs/35-ai-assistant/07-ai-templates.md#blocks.
     *
     * @return list<string>
     */
    public function exits(): array
    {
        return match ($this) {
            self::Step, self::Need, self::Merge => ['next'],
            self::If => ['yes', 'else'],
            self::Tool => ['next', 'found', 'none'],
        };
    }
}
