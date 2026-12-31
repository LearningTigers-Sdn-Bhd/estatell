<?php

namespace App\Enums;

use App\Features\AccountingIntegration;
use App\Features\AiAssistant;
use App\Features\BedRoomTypes;
use App\Features\BookingEngine;
use App\Features\ChannelManager;
use App\Features\Concierge;
use App\Features\DoorLocks;
use App\Features\DynamicRates;
use App\Features\EInvoicing;
use App\Features\ExtraBeds;
use App\Features\Facilities;
use App\Features\Kiosks;
use App\Features\MarketCalendar;
use App\Features\MykadReader;
use App\Features\Pos;
use App\Features\Transportation;
use App\Features\UnitOwners;

/**
 * Per-property features that platform admins turn on or off. Each case maps to a Pennant feature class.
 */
enum PlatformFeature: string
{
    case ChannelManager = 'channel-manager';
    case Transportation = 'transportation';
    case AccountingIntegration = 'accounting-integration';
    case DoorLocks = 'door-locks';
    case EInvoicing = 'e-invoicing';
    case Kiosks = 'kiosks';
    case BookingEngine = 'booking-engine';
    case Concierge = 'concierge';
    case BedRoomTypes = 'bed-room-types';
    case Pos = 'pos';
    case Facilities = 'facilities';
    case AiAssistant = 'ai-assistant';
    case UnitOwners = 'unit-owners';
    case MykadReader = 'mykad-reader';
    case MarketCalendar = 'market-calendar';
    case DynamicRates = 'dynamic-rates';
    case ExtraBeds = 'extra-beds';

    public function label(): string
    {
        return match ($this) {
            self::ChannelManager => __('Channel manager'),
            self::Transportation => __('Transportation'),
            self::AccountingIntegration => __('Accounting integration'),
            self::DoorLocks => __('Door locks'),
            self::EInvoicing => __('E-invoicing'),
            self::Kiosks => __('Kiosks'),
            self::BookingEngine => __('Booking engine'),
            self::Concierge => __('Concierge page'),
            self::BedRoomTypes => __('Dormitory features'),
            self::Pos => __('Point of sale'),
            self::Facilities => __('Facilities and events'),
            self::AiAssistant => __('AI assistant'),
            self::UnitOwners => __('Unit owners'),
            self::MykadReader => __('MyKad Reader'),
            self::MarketCalendar => __('Holidays and events'),
            self::DynamicRates => __('Dynamic rates'),
            self::ExtraBeds => __('Extra beds'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ChannelManager => __('Connect this property to a channel manager and sync OTAs.'),
            self::Transportation => __('How guests travel in and out: boats for island and jetty properties, and road transfers with vans and drivers. Choose which the property uses.'),
            self::AccountingIntegration => __('Push each closed business date to the property\'s accounting software.'),
            self::DoorLocks => __('Door locks for each stay: TTLock PINs and cards from the cloud, and eLock key cards written at the front desk. Choose which the property uses.'),
            self::EInvoicing => __('Submit folios, city ledger invoices and consolidated month-end e-invoices to LHDN MyInvois.'),
            self::Kiosks => __('Self check-in kiosks: pairing, settings and the kiosk API for this property.'),
            self::BookingEngine => __('Let guests book and pay online, on a booking website or through the API.'),
            self::Concierge => __('Guest self check-in on the guest\'s own phone, from a lobby QR code or the pre-check-in link.'),
            self::BedRoomTypes => __('Create room types sold by bed, for dorms. Room types that already sell beds keep working while this is off.'),
            self::Pos => __('Built-in point of sale (registers, shifts, menu, orders, KDS, QR ordering, inventory), restaurant meal check-in and POS API room charges.'),
            self::Facilities => __('Halls, equipment and activities staff book by date and time, and event folios for guests who do not stay.'),
            self::AiAssistant => __('A chat that answers guests and staff, and hands over to staff when it cannot help. Choose its places and capabilities below.'),
            self::UnitOwners => __('The owners of the units a property runs as one hotel: ownership dates and a read-only portal where each owner sees only their own units.'),
            self::MykadReader => __('Fill guest details from a MyKad in a USB card reader at the front desk. Staff can still type IC numbers while this is off.'),
            self::MarketCalendar => __('Public and school holidays and local events on the rate calendar, with reminders to check rates before an event. The hotel keeps its own dates while this is off.'),
            self::DynamicRates => __('Room rates that go up or down with the occupancy of each room type. The hotel sets its own tiers and switch. While this is off, every night sells at its saved rate and the settings are kept.'),
            self::ExtraBeds => __('Extra beds and mattresses: how many the property owns, which rooms have them on which nights, and a price per night. While this is off, beds already assigned stay and are still charged.'),
        };
    }

    /**
     * The parts an admin ticks under the feature: lock providers for Door locks, modes for Transportation. Null for a
     * feature without parts. The stored value is the list of ticked values.
     *
     * @return list<array{value: string, label: string}>|null
     */
    public function choiceOptions(): ?array
    {
        return match ($this) {
            self::DoorLocks => LockProvider::options(),
            self::Transportation => TransportMode::featureOptions(),
            default => null,
        };
    }

    /**
     * The ticked values in a stored Pennant value, in option order. Empty for a feature without parts or while it is off.
     *
     * @return list<string>
     */
    public function choicesFromValue(mixed $value): array
    {
        return match ($this) {
            self::DoorLocks => array_map(fn (LockProvider $provider): string => $provider->value, DoorLocks::fromValue($value)),
            self::Transportation => array_map(fn (TransportMode $mode): string => $mode->value, Transportation::fromValue($value)),
            default => [],
        };
    }

    /**
     * @return class-string
     */
    public function featureClass(): string
    {
        return match ($this) {
            self::ChannelManager => ChannelManager::class,
            self::Transportation => Transportation::class,
            self::AccountingIntegration => AccountingIntegration::class,
            self::DoorLocks => DoorLocks::class,
            self::EInvoicing => EInvoicing::class,
            self::Kiosks => Kiosks::class,
            self::BookingEngine => BookingEngine::class,
            self::Concierge => Concierge::class,
            self::BedRoomTypes => BedRoomTypes::class,
            self::Pos => Pos::class,
            self::Facilities => Facilities::class,
            self::AiAssistant => AiAssistant::class,
            self::UnitOwners => UnitOwners::class,
            self::MykadReader => MykadReader::class,
            self::MarketCalendar => MarketCalendar::class,
            self::DynamicRates => DynamicRates::class,
            self::ExtraBeds => ExtraBeds::class,
        };
    }
}
