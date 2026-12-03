<?php

namespace App\Enums;

use App\Features\AccountingIntegration;
use App\Features\AiAssistant;
use App\Features\BookingEngine;
use App\Features\ChannelManager;
use App\Features\Concierge;
use App\Features\DoorLocks;
use App\Features\EInvoicing;
use App\Features\Kiosks;
use App\Features\Pos;

/**
 * The feature a notification belongs to, for the in-app list and its feature filter. The filter only changes what the
 * list shows; it never stops a notification. See docs/04-notifications/05-in-app-notifications.md#feature-filter.
 */
enum NotificationFeature: string
{
    case NightAudit = 'night_audit';
    case ChannelManager = 'channel_manager';
    case BookingWebsite = 'booking_website';
    case CompanyPortal = 'company_portal';
    case GuestRequests = 'guest_requests';
    case SelfCheckIn = 'self_check_in';
    case Housekeeping = 'housekeeping';
    case AiAssistant = 'ai_assistant';
    case Pos = 'pos';
    case Finance = 'finance';
    case DoorLocks = 'door_locks';
    case AccountAndSetup = 'account_and_setup';

    /**
     * The stored types of the POS notifications, which are not `NotificationType` cases yet and skip the preference
     * matrix, so the list always shows them.
     */
    public const array POS_TYPES = ['pos_low_stock_alert', 'pos_payment_unapplied', 'pos_refund_einvoice_note'];

    public function label(): string
    {
        return match ($this) {
            self::NightAudit => __('Night audit'),
            self::ChannelManager => __('Channel manager'),
            self::BookingWebsite => __('Booking website'),
            self::CompanyPortal => __('Company portal'),
            self::GuestRequests => __('Guest requests'),
            self::SelfCheckIn => __('Self check-in'),
            self::Housekeeping => __('Housekeeping'),
            self::AiAssistant => __('AI assistant'),
            self::Pos => __('POS'),
            self::Finance => __('Finance'),
            self::DoorLocks => __('Door locks'),
            self::AccountAndSetup => __('Account and setup'),
        };
    }

    /**
     * Lucide icon name for the feature filter.
     */
    public function icon(): string
    {
        return match ($this) {
            self::NightAudit => 'moon',
            self::ChannelManager => 'waypoints',
            self::BookingWebsite => 'globe',
            self::CompanyPortal => 'building',
            self::GuestRequests => 'concierge-bell',
            self::SelfCheckIn => 'tablet',
            self::Housekeeping => 'spray-can',
            self::AiAssistant => 'bot',
            self::Pos => 'utensils',
            self::Finance => 'wallet',
            self::DoorLocks => 'lock',
            self::AccountAndSetup => 'settings',
        };
    }

    /**
     * The property features (Pennant) that turn it on: on when any of them is active. Empty means always on.
     *
     * @return list<class-string>
     */
    public function switches(): array
    {
        return match ($this) {
            self::ChannelManager => [ChannelManager::class],
            self::BookingWebsite => [BookingEngine::class],
            self::GuestRequests => [Concierge::class],
            self::SelfCheckIn => [Kiosks::class, Concierge::class],
            self::AiAssistant => [AiAssistant::class],
            self::Pos => [Pos::class],
            self::Finance => [EInvoicing::class, AccountingIntegration::class],
            self::DoorLocks => [DoorLocks::class],
            self::NightAudit, self::CompanyPortal, self::Housekeeping, self::AccountAndSetup => [],
        };
    }

    /**
     * The permissions whose holders receive its notifications. Types sent to one person (the owner, the staff member
     * who acted) have none; those count once the user has received one.
     *
     * @return list<string>
     */
    public function recipientPermissions(): array
    {
        $permissions = [];

        foreach (NotificationType::cases() as $type) {
            if ($type->feature() === $this && $type->recipientPermission() !== null) {
                $permissions[] = $type->recipientPermission();
            }
        }

        if ($this === self::Pos) {
            array_push($permissions, PermissionEnum::PosInventory->value, PermissionEnum::PosManage->value, PermissionEnum::PosRefund->value, PermissionEnum::EInvoiceManage->value);
        }

        return array_values(array_unique($permissions));
    }

    /**
     * The `type` values saved in notification data for this feature.
     *
     * @return list<string>
     */
    public function storedTypes(): array
    {
        $types = array_map(
            fn (NotificationType $type): string => $type->value,
            array_values(array_filter(NotificationType::cases(), fn (NotificationType $type): bool => $type->feature() === $this)),
        );

        return $this === self::Pos ? [...$types, ...self::POS_TYPES] : $types;
    }

    /**
     * The stored types the list shows even when their feature is hidden: in-app types nobody can turn off.
     *
     * @return list<string>
     */
    public static function requiredStoredTypes(): array
    {
        $types = array_map(
            fn (NotificationType $type): string => $type->value,
            array_values(array_filter(
                NotificationType::cases(),
                fn (NotificationType $type): bool => $type->feature() !== null
                    && $type->defaultEnabled(NotificationChannel::Database)
                    && ! $type->canOptOut(NotificationChannel::Database),
            )),
        );

        return [...$types, ...self::POS_TYPES];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $feature): array => ['value' => $feature->value, 'label' => $feature->label()],
            self::cases(),
        );
    }
}
