<?php

namespace App\Enums;

/**
 * The Channex webhook events that show as alerts on the admin Channels tab, and the problems estatell finds itself
 * (a structure sync or removal that failed, a connection that was changed or deleted at Channex, an OTA collected payment that could not be posted).
 */
enum ChannelAlertEvent: string
{
    case NonAckedBooking = 'non_acked_booking';
    case BookingUnmappedRoom = 'booking_unmapped_room';
    case BookingUnmappedRate = 'booking_unmapped_rate';
    case SyncError = 'sync_error';
    case RateError = 'rate_error';
    case ChannelRemovalWarning = 'channel_removal_warning';
    case PropertyRemovalWarning = 'property_removal_warning';
    case ConnectionChanged = 'connection_changed';
    case StructureSyncFailed = 'structure_sync_failed';
    case RemovalBlocked = 'removal_blocked';
    case CancellationNotApplied = 'cancellation_not_applied';
    case OtaPaymentNotPosted = 'ota_payment_not_posted';

    public function label(): string
    {
        return match ($this) {
            self::NonAckedBooking => __('Not acknowledged booking'),
            self::BookingUnmappedRoom => __('Unmapped room'),
            self::BookingUnmappedRate => __('Unmapped rate'),
            self::SyncError => __('Sync error'),
            self::RateError => __('Rate error'),
            self::ChannelRemovalWarning => __('Connection will be deleted'),
            self::PropertyRemovalWarning => __('Property will be deleted'),
            self::ConnectionChanged => __('Connection changed'),
            self::StructureSyncFailed => __('Structure sync failed'),
            self::RemovalBlocked => __('Removal blocked'),
            self::CancellationNotApplied => __('Cancellation not applied'),
            self::OtaPaymentNotPosted => __('OTA payment not posted'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::NonAckedBooking => Tone::Warning,
            self::BookingUnmappedRoom, self::BookingUnmappedRate, self::SyncError, self::RateError, self::StructureSyncFailed,
            self::ChannelRemovalWarning, self::PropertyRemovalWarning, self::ConnectionChanged => Tone::Danger,
            self::RemovalBlocked, self::OtaPaymentNotPosted, self::CancellationNotApplied => Tone::Warning,
        };
    }

    /**
     * Whether Channex repeats the event with a nearer deletion date, so the newest one is kept.
     */
    public function isRemovalWarning(): bool
    {
        return $this === self::ChannelRemovalWarning || $this === self::PropertyRemovalWarning;
    }
}
