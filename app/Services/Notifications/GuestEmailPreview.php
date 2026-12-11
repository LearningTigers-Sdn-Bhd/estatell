<?php

namespace App\Services\Notifications;

use App\Enums\GuestEmail;
use App\Models\Property;
use App\Notifications\ConciergeStayLink;
use App\Notifications\GuestPaymentReminder;
use App\Notifications\OnlineBookingConfirmed;
use App\Notifications\PreArrivalInformation;
use App\Notifications\StayCheckedOutThanks;
use App\Services\EInvoice\EInvoiceGuestEmail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;

/**
 * A guest email as the guest gets it: the real mail template, rendered to HTML. Settings › Emails shows it with example
 * details while staff edit the wording, and the e-invoice Email to guest dialog shows it with the real details. Using
 * the template the email is sent with keeps the preview exact.
 */
class GuestEmailPreview
{
    public function __construct(
        private EInvoiceGuestEmail $eInvoiceGuestEmail,
        private BookingEmailValues $bookingValues,
        private GuestEmailText $text,
        private GuestEmailSender $sender,
    ) {}

    /**
     * The email with the given wording and example details.
     *
     * @return array{subject: string, reply_to: string|null, html: string}
     */
    public function example(Property $property, GuestEmail $email, string $subject, string $body): array
    {
        if ($email !== GuestEmail::EInvoice) {
            return $this->bookingExample($property, $email, $subject, $body);
        }

        $filled = $this->eInvoiceGuestEmail->example($property, $subject, $body);
        $notification = $this->eInvoiceGuestEmail->notification($filled);

        return [
            'subject' => $filled['subject'],
            'reply_to' => $filled['reply_to'],
            'html' => $this->html($notification),
        ];
    }

    /**
     * A booking email with example booking details. The door PIN shows as dots.
     *
     * @return array{subject: string, reply_to: string|null, html: string}
     */
    private function bookingExample(Property $property, GuestEmail $email, string $subject, string $body): array
    {
        $values = $this->bookingValues->example($property);
        $content = $this->text->compose(['subject' => $subject, 'body' => $body], $values);
        [$subject, $paragraphs] = [$content['subject'], $content['paragraphs']];

        $notification = match ($email) {
            GuestEmail::BookingConfirmation => new OnlineBookingConfirmed($subject, $paragraphs, $values['reference'], $values['short_code'], $property->name, $values['arrival'], $values['departure'], ['Deluxe King'], $values['total'], $values['manage_link']),
            GuestEmail::ThankYou => new StayCheckedOutThanks($subject, $paragraphs, $property->name, $values['reference'], $values['arrival'], $values['departure'], 'https://stay.estatell.com/example'),
            GuestEmail::ConciergeStayLink => new ConciergeStayLink($subject, $paragraphs, $property->name, $values['arrival'], $values['departure'], 'https://stay.estatell.com/example', '101', '••••', $values['departure'].', 12:00 PM'),
            GuestEmail::PaymentReminder => new GuestPaymentReminder($subject, $paragraphs, $property->name, $values['reference'], $values['short_code'], $values['arrival'], $values['departure'], $values['balance']),
            GuestEmail::PreArrival => new PreArrivalInformation($subject, $paragraphs, $property->name, $values['reference'], $values['short_code'], $values['arrival'], $values['departure'], $values['manage_link']),
            default => throw new \LogicException("{$email->value} has fixed text."),
        };

        return [
            'subject' => $subject,
            'reply_to' => $this->sender->for($property)->replyTo,
            'html' => $this->html($notification),
        ];
    }

    /**
     * The HTML of a mail notification, as the mail template renders it.
     */
    public function html(Notification $notification): string
    {
        /** @phpstan-ignore method.notFound (every guest email notification sends by mail) */
        return (string) $notification->toMail(new AnonymousNotifiable)->render();
    }
}
