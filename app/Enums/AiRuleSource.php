<?php

namespace App\Enums;

/**
 * Where one of a property's AI rules comes from: From template, Property copy or Property only. See
 * docs/35-ai-assistant/07-ai-templates.md#terms.
 */
enum AiRuleSource: string
{
    case FromTemplate = 'from_template';
    case PropertyCopy = 'property_copy';
    case PropertyOnly = 'property_only';

    public function label(): string
    {
        return match ($this) {
            self::FromTemplate => __('From template'),
            self::PropertyCopy => __('Property copy'),
            self::PropertyOnly => __('Property only'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::FromTemplate => Tone::Info,
            self::PropertyCopy => Tone::Neutral,
            self::PropertyOnly => Tone::Success,
        };
    }

    /**
     * What the source means, for the side panel.
     */
    public function description(): string
    {
        return match ($this) {
            self::FromTemplate => __('Uses the template\'s rule as it is. Only the template can change it.'),
            self::PropertyCopy => __('This property\'s copy of a template rule. The property may change it.'),
            self::PropertyOnly => __('Added for this property. No template has it.'),
        };
    }
}
