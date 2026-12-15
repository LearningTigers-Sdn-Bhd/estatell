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
    case ChatChannel = 'chat_channel';
    case Merge = 'merge';

    public function label(): string
    {
        return match ($this) {
            self::Step => __('Step'),
            self::Need => __('Need'),
            self::If => __('If'),
            self::Tool => __('Tool'),
            self::ChatChannel => __('Chat channel'),
            self::Merge => __('Merge'),
        };
    }

    /**
     * The exits an arrow may leave this block from. Null means any name: a Chat channel exit is a channel. See
     * docs/35-ai-assistant/07-ai-templates.md#blocks.
     *
     * @return list<string>|null
     */
    public function exits(): ?array
    {
        return match ($this) {
            self::Step, self::Need, self::Merge => ['next'],
            self::If => ['yes', 'else'],
            self::Tool => ['next', 'found', 'none'],
            self::ChatChannel => null,
        };
    }
}
