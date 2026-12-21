<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * What a property uses estatell for: the full PMS, or only the Channel Manager. A Channel Manager only property opens
 * only the pages in `allowedRoutes()`; every other property page answers 404 and leaves the menu. Set by platform
 * admins. See docs/01-platform/12-channel-manager-only.md.
 */
enum PropertyProduct: string
{
    case FullPms = 'full_pms';
    case ChannelManagerOnly = 'channel_manager_only';

    public function label(): string
    {
        return match ($this) {
            self::FullPms => __('Full PMS'),
            self::ChannelManagerOnly => __('Channel Manager only'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::FullPms => __('Front desk, folios, night audit and every module the property has turned on.'),
            self::ChannelManagerOnly => __('Rates, rooms, OTA bookings, guest messages and reviews. No front desk, folios or night audit.'),
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $product): array => ['value' => $product->value, 'label' => $product->label(), 'description' => $product->description()], self::cases());
    }

    /**
     * The property route names a Channel Manager only property opens. Each entry opens that route and the routes named
     * under it (`rates` opens `rates.calendar`). Null for the full PMS: every route is open.
     *
     * @return list<string>|null
     */
    public function allowedRoutes(): ?array
    {
        return match ($this) {
            self::FullPms => null,
            self::ChannelManagerOnly => [
                'dashboard',
                'property',
                'business-date.show',
                'channel-manager',
                'ai-chats.count',
                'ai-chats.ota',
                'rates',
                'front-desk.room-blocks',
                'settings.edit',
                'settings.update',
                'settings.business',
                'settings.profile',
                'settings.support',
                'settings.logo',
                'settings.photos',
                'settings.appearance',
                'settings.notifications',
                'settings.staff',
                'settings.roles',
                'settings.room-types',
                'settings.room-groups',
                'settings.rooms',
                'settings.rate-plans',
                'settings.age-groups',
                'settings.meal-periods',
                'settings.taxes',
            ],
        };
    }

    public function allowsRoute(?string $routeName): bool
    {
        $allowed = $this->allowedRoutes();

        if ($allowed === null) {
            return true;
        }

        return $routeName !== null && collect($allowed)->contains(fn (string $name): bool => $routeName === $name || Str::startsWith($routeName, "{$name}."));
    }
}
