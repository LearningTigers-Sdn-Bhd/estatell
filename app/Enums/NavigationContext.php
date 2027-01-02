<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * The staff areas (rail items), in menu order. The active context comes from the current route name. GroupFrontDesk
 * and GroupReports are the two areas of group mode (`GroupNavigation`) and never show inside a property.
 */
enum NavigationContext: string
{
    case FrontDesk = 'front-desk';
    case Products = 'products';
    case Pos = 'pos';
    case UnitOwners = 'unit-owners';
    case Finance = 'finance';
    case Reports = 'reports';
    case ActivityLog = 'activity-log';
    case Settings = 'settings';
    case GroupFrontDesk = 'group-front-desk';
    case GroupReports = 'group-reports';

    public function label(): string
    {
        return match ($this) {
            self::FrontDesk => __('Front desk'),
            self::Pos => __('POS'),
            self::UnitOwners => __('Owners'),
            self::Finance => __('Finance'),
            self::Products => __('Products'),
            self::Reports => __('Reports'),
            self::ActivityLog => __('Log'),
            self::Settings => __('Settings'),
            self::GroupFrontDesk => __('Front desk'),
            self::GroupReports => __('Reports'),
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
            self::UnitOwners => 'key-round',
            self::Finance => 'wallet',
            self::Products => 'package',
            self::Reports => 'chart-column',
            self::ActivityLog => 'activity',
            self::Settings => 'settings',
            self::GroupFrontDesk => 'concierge-bell',
            self::GroupReports => 'chart-column',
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
            self::UnitOwners => [
                'settings.unit-owners.*',
                'finance.owner-statements.*',
                'finance.property-costs.*',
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
                'settings.extra-beds.*',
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
            self::ActivityLog => ['reports.activity-log', 'reports.sent-emails'],
            self::Settings => ['settings.*', 'channel-manager.*'],
            self::GroupFrontDesk => [
                'group.dashboard',
                'group.reservations',
                'group.reservations.*',
                'group.timeline',
                'group.peek',
            ],
            self::GroupReports => [
                'group.forecast',
                'group.forecast.*',
                'group.reports',
                'group.reports.*',
                'group.property-reports',
                'group.property-reports.*',
            ],
        };
    }

    /**
     * An exact route name wins over a wildcard pattern, so an area such as Log (Property Changelogs) can sit after the area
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
