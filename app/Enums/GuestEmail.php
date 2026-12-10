<?php

namespace App\Enums;

use LogicException;

/**
 * An email to a guest about a booking. Every case is logged in Sent emails. The editable ones (see `isEditable()`) hold
 * the default text and the placeholders staff may use to rewrite the subject and message in Settings › Emails. The
 * button and the details table are fixed, so a property cannot remove the link the guest needs.
 * See docs/38-guest-emails/02-emails.md#built-in-emails.
 */
enum GuestEmail: string
{
    case BookingConfirmation = 'booking_confirmation';
    case BookingCancelled = 'booking_cancelled';
    case LatePaymentRefunded = 'late_payment_refunded';
    case WalkInConfirmed = 'walk_in_confirmed';
    case ConciergeStayLink = 'concierge_stay_link';
    case ThankYou = 'thank_you';
    case EInvoice = 'e_invoice';

    public function label(): string
    {
        return match ($this) {
            self::BookingConfirmation => __('Booking confirmation'),
            self::BookingCancelled => __('Cancellation'),
            self::LatePaymentRefunded => __('Late payment refund'),
            self::WalkInConfirmed => __('Walk-in confirmation'),
            self::ConciergeStayLink => __('Concierge stay link'),
            self::ThankYou => __('Thank you'),
            self::EInvoice => __('E-invoice for the guest'),
        };
    }

    /**
     * The property can rewrite its subject and message in Settings › Emails. The others keep their fixed text.
     */
    public function isEditable(): bool
    {
        return $this === self::EInvoice;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $email): array => ['value' => $email->value, 'label' => $email->label()],
            self::cases(),
        );
    }

    /**
     * The part of the app that sends it, for grouping the Settings › Emails list.
     */
    public function module(): string
    {
        return match ($this) {
            self::BookingConfirmation, self::BookingCancelled, self::LatePaymentRefunded => __('Booking engine'),
            self::WalkInConfirmed, self::ConciergeStayLink, self::ThankYou => __('Front desk'),
            self::EInvoice => __('E-invoicing'),
        };
    }

    /**
     * When it goes out, for the Settings › Emails list.
     */
    public function sentWhen(): string
    {
        return match ($this) {
            self::BookingConfirmation => __('A booking engine booking is confirmed.'),
            self::BookingCancelled => __('The guest cancels a booking engine booking.'),
            self::LatePaymentRefunded => __('A guest paid after the hold expired and the payment is refunded.'),
            self::WalkInConfirmed => __('A walk-in books at the kiosk or by self check-in.'),
            self::ConciergeStayLink => __('After check-in, once the door PIN is ready.'),
            self::ThankYou => __('After check-out.'),
            self::EInvoice => __('Staff press Email to guest on an e-invoice LHDN accepted.'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::EInvoice => __('Sent when staff press Email to guest on an e-invoice LHDN accepted. A View e-invoice button and the e-invoice details are added below your message.'),
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::EInvoice => __('Your e-invoice from {hotel_name}'),
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::EInvoice => __("Dear {guest_name},\n\nThank you for staying with us. Your e-invoice {invoice_number} for {amount} has been accepted by LHDN, the Malaysian tax authority.\n\nPress the button below to view it on MyInvois. You can download it or keep the link for your records.\n\nIf any details are wrong, reply to this email and we will correct it."),
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }

    /**
     * The placeholders staff may type, with what each becomes and an example.
     *
     * @return list<array{key: string, label: string, example: string}>
     */
    public function placeholders(): array
    {
        return match ($this) {
            self::EInvoice => [
                ['key' => 'guest_name', 'label' => __('Name on the e-invoice'), 'example' => 'Ahmad Razak'],
                ['key' => 'hotel_name', 'label' => __('Your property name'), 'example' => 'Boreno Hotel'],
                ['key' => 'invoice_number', 'label' => __('E-invoice number'), 'example' => 'INV-2026-0012'],
                ['key' => 'amount', 'label' => __('Total with tax'), 'example' => 'MYR 754.00'],
                ['key' => 'stay_dates', 'label' => __('Stay dates'), 'example' => '20 Oct – 21 Oct 2026'],
            ],
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }
}
