<?php

namespace App\Enums;

/**
 * What a hotel sees of an OTA connection. The team's own states (Draft, Mapped, Error) are folded into it.
 */
enum ChannelOwnerStatus: string
{
    case BeingConnected = 'being_connected';
    case Live = 'live';
    case Paused = 'paused';

    public static function fromConnection(ChannelConnectionStatus $status, ChannelPropertyStatus $property): self
    {
        return match (true) {
            in_array($status, [ChannelConnectionStatus::Draft, ChannelConnectionStatus::Mapped], true) => self::BeingConnected,
            $status === ChannelConnectionStatus::Active && $property === ChannelPropertyStatus::Synced => self::Live,
            default => self::Paused,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::BeingConnected => __('Being connected'),
            self::Live => __('Live'),
            self::Paused => __('Paused by the team'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::BeingConnected => Tone::Info,
            self::Live => Tone::Success,
            self::Paused => Tone::Warning,
        };
    }
}
