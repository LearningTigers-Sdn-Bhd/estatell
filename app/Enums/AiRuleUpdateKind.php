<?php

namespace App\Enums;

/**
 * How one rule differs between the template version a property is based on and the template's live version, in
 * Compare. See docs/35-ai-assistant/07-ai-templates.md#template-to-property.
 */
enum AiRuleUpdateKind: string
{
    case New = 'new';
    case Changed = 'changed';
    case ChangedHereToo = 'changed_here_too';
    case Removed = 'removed';
    case NowUnlocked = 'now_unlocked';
    case NowLocked = 'now_locked';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New'),
            self::Changed => __('Changed'),
            self::ChangedHereToo => __('Changed here too'),
            self::Removed => __('Removed'),
            self::NowUnlocked => __('Now unlocked'),
            self::NowLocked => __('Now locked'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::New => Tone::Success,
            self::Changed => Tone::Info,
            self::ChangedHereToo => Tone::Warning,
            self::Removed => Tone::Danger,
            self::NowUnlocked, self::NowLocked => Tone::Neutral,
        };
    }

    /**
     * What taking the update does to this rule, for the row.
     */
    public function description(): string
    {
        return match ($this) {
            self::New => __('The template added this rule. Tick it to add it here.'),
            self::Changed => __('The template changed this rule. This property has not. Tick it to take the new wording.'),
            self::ChangedHereToo => __('The template and this property both changed this rule. Tick it to replace this property\'s wording.'),
            self::Removed => __('The template removed this rule. Tick it to remove it here; untick it to keep it as Property only.'),
            self::NowUnlocked => __('The template unlocked this rule. It becomes a Property copy, so this property keeps it.'),
            self::NowLocked => __('The template locked this rule. Its rule replaces this property\'s copy.'),
        };
    }

    /**
     * Whether the admin chooses: Now unlocked is always taken, and Now locked already reached guests.
     */
    public function isChoice(): bool
    {
        return ! in_array($this, [self::NowUnlocked, self::NowLocked], true);
    }
}
