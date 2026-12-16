<?php

namespace App\Data\AiAssistant;

use App\Actions\AiAssistant\SetAiTemplateStatus;
use App\Data\Shared\BadgeData;
use App\Enums\AiTemplateStatus;
use App\Models\AiTemplate;
use Spatie\LaravelData\Data;

/**
 * One row of Admin › Content › AI templates. Needs `liveVersion` loaded. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#the-list.
 */
class AiTemplateData extends Data
{
    /**
     * @param  list<array{value: string, label: string}>  $transitions  The statuses it can move to, with the button text.
     * @param  string|null  $deleteBlockedReason  Why Delete is refused, or null when it is allowed.
     */
    public function __construct(
        public int $id,
        public string $key,
        public string $name,
        public bool $isDefault,
        public BadgeData $status,
        public ?int $liveNumber,
        public ?string $lastPublishedOn,
        public int $propertiesCount,
        public array $transitions,
        public ?string $deleteBlockedReason,
    ) {}

    public static function fromModel(AiTemplate $template, int $propertiesCount, bool $isInUse): self
    {
        $live = $template->liveVersion;
        $isDefault = $template->key === AiTemplate::DEFAULT_KEY;

        return new self(
            id: $template->id,
            key: $template->key,
            name: $template->name,
            isDefault: $isDefault,
            status: new BadgeData($template->status->value, $template->status->label(), $template->status->tone()),
            liveNumber: $live?->number,
            lastPublishedOn: $live?->published_at?->format('Y-m-d'),
            propertiesCount: $propertiesCount,
            transitions: array_values(array_map(
                fn (AiTemplateStatus $status): array => ['value' => $status->value, 'label' => $status->actionLabel()],
                array_filter(AiTemplateStatus::cases(), fn (AiTemplateStatus $status): bool => SetAiTemplateStatus::allows($template, $status, $live !== null)),
            )),
            deleteBlockedReason: match (true) {
                $isDefault => __('Default cannot be deleted. New properties start on it.'),
                $isInUse => __('Properties use this template. Move them to another template first.'),
                default => null,
            },
        );
    }
}
