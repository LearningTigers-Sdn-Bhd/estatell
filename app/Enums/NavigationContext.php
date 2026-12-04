<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * The staff areas (sidebar contexts), in menu order. The active context comes from the current route name. Group is
 * the only context of group mode (`GroupNavigation`) and never shows inside a property.
 */
enum NavigationContext: string
{
    case FrontDesk = 'front-desk';
    case Pos = 'pos';
    case Finance = 'finance';
    case Products = 'products';
    case Reports = 'reports';
    case ActivityLog = 'activity-log';
    case Settings = 'settings';
    case Group = 'group';

    public function label(): string
    {
        return match ($this) {
            self::FrontDesk => __('Front desk'),
            self::Pos => __('POS'),
            self::Finance => __('Finance'),
            self::Products => __('Products'),
            self::Reports => __('Reports'),
            self::ActivityLog => __('Activity log'),
            self::Settings => __('Settings'),
            self::Group => __('Group'),
        };
    }

    /**
     * Lucide icon name, mapped to a component in the frontend.
     */
    public function icon(): string
    {
        return match ($this) {
            self::FrontDesk => 'concierge-bell',
            self::Pos => 'utensils',
            self::Finance => 'wallet',
            self::Products => 'package',
            self::Reports => 'chart-column',
            self::ActivityLog => 'activity',
            self::Settings => 'settings',
            self::Group => 'network',
        };
    }

    /**
     * Route name patterns that belong to this context. See docs/routing.md.
     *
     * @return list<string>
     */
    public function routePatterns(): array
    {
        return match ($this) {
            self::FrontDesk => [
                'dashboard',
                'front-desk.*',
                'reservations.*',
                'guests.*',
                'housekeeping.*',
                'guest-requests.*',
                'boats.*',
                'rates.*',
                'night-audit.*',
                'reports.house-status',
            ],
            self::Pos => [
                'pos.*',
                'restaurant.meal-check-in.*',
                'settings.pos-outlets.*',
                'settings.pos-api-clients.*',
                'settings.pos.*',
            ],
            self::Finance => [
                'finance.*',
                'settings.bank-accounts.*',
                'settings.agent-payments.*',
                'settings.e-invoice.*',
                'settings.accounting.*',
            ],
            self::Products => [
                'settings.room-types.*',
                'settings.rooms.*',
                'settings.room-groups.*',
                'settings.rate-plans.*',
                'settings.room-revenue.*',
                'settings.discounts.*',
                'settings.charge-items.*',
                'settings.facilities.*',
                'settings.activities.*',
                'settings.transportation',
                'settings.transportation.*',
                'settings.boats',
                'settings.boats.*',
                'settings.transfers',
                'settings.transfers.*',
                'settings.taxes.*',
                'settings.payment-methods.*',
            ],
            self::Reports => ['reports.*'],
            self::ActivityLog => ['reports.activity-log'],
            self::Settings => ['settings.*'],
            self::Group => ['group.*'],
        };
    }

    /**
     * An exact route name wins over a wildcard pattern, so a one-page area such as Activity log can sit after the area
     * whose wildcard also matches it. Among wildcards the first context in menu order wins.
     */
    public static function forRoute(?string $routeName): ?self
    {
        if ($routeName === null) {
            return null;
        }

        foreach (self::cases() as $context) {
            if (in_array($routeName, $context->routePatterns(), true)) {
                return $context;
            }
        }

        foreach (self::cases() as $context) {
            if (Str::is($context->routePatterns(), $routeName)) {
                return $context;
            }
        }

        return null;
    }
}
