<?php

namespace App\Enums;

/**
 * One kind of box on the AI template canvas. See docs/35-ai-assistant/07-ai-templates.md#blocks.
 */
enum AiRuleBlockKind: string
{
    case Always = 'always';
    case When = 'when';
    case Need = 'need';
    case If = 'if';
    case Tool = 'tool';
    case ChatChannel = 'chat_channel';
    case Then = 'then';
    case Merge = 'merge';

    public function label(): string
    {
        return match ($this) {
            self::Always => __('Always'),
            self::When => __('When'),
            self::Need => __('Need'),
            self::If => __('If'),
            self::Tool => __('Tool'),
            self::ChatChannel => __('Chat channel'),
            self::Then => __('Then'),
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
            self::Always => [],
            self::When, self::Need, self::Then, self::Merge => ['next'],
            self::If => ['yes', 'else'],
            self::Tool => ['next', 'found', 'none'],
            self::ChatChannel => null,
        };
    }

    /**
     * Whether this block starts a rule: every rule has exactly one, and no arrow points into it.
     */
    public function startsRule(): bool
    {
        return in_array($this, [self::Always, self::When], true);
    }
}
