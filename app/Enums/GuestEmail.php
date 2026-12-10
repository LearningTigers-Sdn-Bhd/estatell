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
    case PaymentReminder = 'payment_reminder';
    case PreArrival = 'pre_arrival';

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
            self::PaymentReminder => __('Payment reminder'),
            self::PreArrival => __('Pre-arrival information'),
        };
    }

    /**
     * A reminder the scheduler sends before arrival. The property can turn it off, but not change its timing.
     * See docs/38-guest-emails/05-automatic-emails.md#reminders.
     */
    public function isReminder(): bool
    {
        return $this === self::PaymentReminder || $this === self::PreArrival;
    }

    /**
     * The property can rewrite its subject and message in Settings › Emails. The others keep their fixed text.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::BookingConfirmation, self::ConciergeStayLink, self::ThankYou, self::EInvoice, self::PaymentReminder, self::PreArrival], true);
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
            self::PaymentReminder, self::PreArrival => __('Reminders'),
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
            self::PaymentReminder => __('14 days before arrival at 9:00, when a balance is due.'),
            self::PreArrival => __('2 days before arrival at 10:00.'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BookingConfirmation => __('Sent when a booking engine booking is confirmed. The booking details and a Manage booking button are added below your message.'),
            self::ConciergeStayLink => __('Sent after check-in, once the door PIN is ready. The stay details, the door PIN and an Open my stay button are added below your message.'),
            self::ThankYou => __('Sent after check-out. The stay details, and the link to the invoice and receipts when Concierge is on, are added below your message.'),
            self::EInvoice => __('Sent when staff press Email to guest on an e-invoice LHDN accepted. A View e-invoice button and the e-invoice details are added below your message.'),
            self::PaymentReminder => __('Sent 14 days before arrival at 9:00 when a balance is due, unless a company pays or the booking came from an OTA. The booking details and the balance are added below your message.'),
            self::PreArrival => __('Sent 2 days before arrival at 10:00. The booking details, and a Manage booking button for booking website bookings, are added below your message.'),
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::BookingConfirmation => __('Your booking at {hotel_name} is confirmed'),
            self::ConciergeStayLink => __('Your stay at {hotel_name}: your link'),
            self::ThankYou => __('Thank you for staying at {hotel_name}'),
            self::EInvoice => __('Your e-invoice from {hotel_name}'),
            self::PaymentReminder => __('Balance due for your booking {short_code}'),
            self::PreArrival => __('See you soon at {hotel_name}'),
            default => throw new LogicException("{$this->value} has fixed text."),
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::BookingConfirmation => __("Hello {guest_name},\n\nThank you for booking with {hotel_name}. Your payment is received and your rooms are held for you.\n\nUse the link below to view your booking or to cancel it."),
            self::ConciergeStayLink => __("Hello {guest_name},\n\nWelcome to {hotel_name}. Use the link below during your stay to ask the front desk for something, see your bill and documents, and check out."),
            self::ThankYou => __("Hello {guest_name},\n\nYou are checked out. Thank you for staying with {hotel_name}. We hope to see you again."),
            self::EInvoice => __("Dear {guest_name},\n\nThank you for staying with us. Your e-invoice {invoice_number} for {amount} has been accepted by LHDN, the Malaysian tax authority.\n\nPress the button below to view it on MyInvois. You can download it or keep the link for your records.\n\nIf any details are wrong, reply to this email and we will correct it."),
            self::PaymentReminder => __("Hello {guest_name},\n\nYou arrive at {hotel_name} on {arrival}. The balance of your booking is {balance}.\n\nTo pay, reply to this email or call us on {hotel_phone}."),
            self::PreArrival => __("Hello {guest_name},\n\nWe look forward to welcoming you to {hotel_name} on {arrival}.\n\nIf you have any questions before you arrive, reply to this email or call us on {hotel_phone}."),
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
            self::BookingConfirmation, self::ConciergeStayLink, self::ThankYou, self::PreArrival => self::bookingPlaceholders(),
            self::PaymentReminder => [
                ...self::bookingPlaceholders(),
                ['key' => 'balance', 'label' => __('Balance due, with currency'), 'example' => 'MYR 320.00'],
            ],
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

    /**
     * The placeholders every booking email shares. See docs/38-guest-emails/02-emails.md#placeholders.
     *
     * @return list<array{key: string, label: string, example: string}>
     */
    private static function bookingPlaceholders(): array
    {
        return [
            ['key' => 'guest_name', 'label' => __('Name of the guest the email goes to'), 'example' => 'Ali'],
            ['key' => 'booker_name', 'label' => __('Name of the booker'), 'example' => 'Ali Hassan'],
            ['key' => 'short_code', 'label' => __('Booking code'), 'example' => 'K7P2Q'],
            ['key' => 'reference', 'label' => __('Reservation reference'), 'example' => 'R-1042'],
            ['key' => 'arrival', 'label' => __('Arrival date'), 'example' => '20 Oct 2026'],
            ['key' => 'departure', 'label' => __('Departure date'), 'example' => '22 Oct 2026'],
            ['key' => 'nights', 'label' => __('Number of nights'), 'example' => '2'],
            ['key' => 'total', 'label' => __('Booking total, empty when a company pays'), 'example' => 'MYR 480.00'],
            ['key' => 'manage_link', 'label' => __('Manage booking link, booking engine bookings only'), 'example' => 'https://booking.estatell.com/manage/…'],
            ['key' => 'hotel_name', 'label' => __('Your property name'), 'example' => 'Boreno Hotel'],
            ['key' => 'hotel_phone', 'label' => __('Your property phone'), 'example' => '+60 88 123 456'],
        ];
    }
}
