<?php

namespace App\Enums;

/**
 * What a visitor wants a quote for. The NoddingGate form posts the same values. See docs/01-platform/08-contact-enquiries.md.
 */
enum ContactEnquiryInterest: string
{
    case PropertyManagementSystem = 'pms';
    case ChannelManager = 'channel_manager';
    case WebsiteDesign = 'website_design';
    case PaymentGateway = 'payment_gateway';
    case SmartLocks = 'smart_locks';
    case SelfCheckInKiosk = 'self_check_in_kiosk';
    case SelfCheckInSystem = 'self_check_in_system';
    case OperationsConsulting = 'operations_consulting';

    public function label(): string
    {
        return match ($this) {
            self::PropertyManagementSystem => __('Property management system'),
            self::ChannelManager => __('Channel manager'),
            self::WebsiteDesign => __('Website design'),
            self::PaymentGateway => __('Payment gateway'),
            self::SmartLocks => __('Smart locks'),
            self::SelfCheckInKiosk => __('Self check-in kiosk'),
            self::SelfCheckInSystem => __('Self check-in system'),
            self::OperationsConsulting => __('Operations consulting'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
