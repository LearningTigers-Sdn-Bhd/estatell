<?php

namespace App\Data\Channels;

use App\Enums\SwatchColor;
use App\Models\OtaChannel;
use Spatie\LaravelData\Data;

class OtaChannelData extends Data
{
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public int $sortOrder,
        public bool $isActive,
        public bool $isOther,
        public SwatchColor $defaultColor,
        public ?string $logoUrl,
        public ?string $logoOriginalUrl,
        public ?string $adapterCode,
    ) {}

    /** Eager load `media` for a list. */
    public static function fromModel(OtaChannel $channel): self
    {
        return new self(
            id: $channel->id,
            code: $channel->code,
            name: $channel->name,
            sortOrder: $channel->sort_order,
            isActive: $channel->is_active,
            isOther: $channel->is_other,
            defaultColor: SwatchColor::forOtaChannelCode($channel->code),
            logoUrl: $channel->logoUrl(),
            logoOriginalUrl: $channel->logoOriginalUrl(),
            adapterCode: $channel->channex_code,
        );
    }
}
