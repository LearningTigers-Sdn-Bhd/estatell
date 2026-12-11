<?php

namespace App\Services\Notifications;

use App\Enums\GuestEmail;
use App\Features\BookingEngine;
use App\Features\Concierge;
use App\Features\EInvoicing;
use App\Models\Property;
use App\Models\PropertyGuestEmail;
use Laravel\Pennant\Feature;

/**
 * Reads the subject and message a property uses for a guest email, and fills in its placeholders. Also holds the link
 * guard that keeps the wording out of spam. See docs/38-guest-emails/02-emails.md.
 */
class GuestEmailText
{
    /** Saving refuses text with more links than this, in the subject and message together. */
    public const int MAX_LINKS = 2;

    /** URL shorteners. Saving refuses a link to one: spam filters score them down. */
    public const array SHORTENERS = ['bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'ow.ly', 'is.gd', 'buff.ly', 'rebrand.ly', 'cutt.ly', 'shorturl.at', 's.id', 'tiny.cc', 'rb.gy'];

    /**
     * The editable guest emails this property sends, given its features.
     *
     * @return list<GuestEmail>
     */
    public function available(Property $property): array
    {
        $available = [];
        foreach (GuestEmail::cases() as $email) {
            $sends = $email->isEditable() && match ($email) {
                GuestEmail::BookingConfirmation => Feature::for($property)->active(BookingEngine::class),
                GuestEmail::ConciergeStayLink => Feature::for($property)->active(Concierge::class),
                GuestEmail::EInvoice => Feature::for($property)->active(EInvoicing::class),
                default => true,
            };

            if ($sends) {
                $available[] = $email;
            }
        }

        return $available;
    }

    /**
     * The property's own text, or the default when it has none.
     *
     * @return array{subject: string, body: string, customised: bool}
     */
    public function for(Property $property, GuestEmail $email): array
    {
        $saved = PropertyGuestEmail::query()
            ->where('property_id', $property->id)
            ->where('email', $email)
            ->first();

        return [
            'subject' => $saved->subject ?? $email->defaultSubject(),
            'body' => $saved->body ?? $email->defaultBody(),
            'customised' => $saved !== null,
        ];
    }

    /**
     * The subject and message with the placeholders filled in, the message as one entry per paragraph.
     *
     * @param  array{subject: string, body: string}  $text
     * @param  array<string, string>  $values
     * @return array{subject: string, paragraphs: list<string>}
     */
    public function compose(array $text, array $values): array
    {
        $body = $this->fill($text['body'], $values);

        return [
            'subject' => $this->fill($text['subject'], $values),
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', $body) ?: []), fn (string $paragraph): bool => $paragraph !== '')),
        ];
    }

    /**
     * The number of links in the text: each `http://`, `https://` or `www.` address.
     */
    public function linkCount(string $text): int
    {
        return preg_match_all('~\b(?:https?://|www\.)~i', $text) ?: 0;
    }

    /**
     * Whether the text links to a URL shortener, such as bit.ly.
     */
    public function hasShortLink(string $text): bool
    {
        $hosts = implode('|', array_map(fn (string $host): string => preg_quote($host, '~'), self::SHORTENERS));

        return preg_match('~(?<![a-z0-9.-])(?:https?://)?(?:www\.)?(?:'.$hosts.')/~i', $text) === 1;
    }

    /**
     * Replaces each `{placeholder}` with its value. A placeholder with no value becomes an empty string.
     *
     * @param  array<string, string>  $values
     */
    public function fill(string $text, array $values): string
    {
        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $match): string => $values[$match[1]] ?? '', $text);
    }

    /**
     * Placeholders in the text that the email does not know, for example a typo such as `{guestname}`.
     *
     * @return list<string>
     */
    public function unknownPlaceholders(GuestEmail $email, string $text): array
    {
        preg_match_all('/\{([^{}]*)\}/', $text, $matches);
        $known = array_column($email->placeholders(), 'key');

        return array_values(array_unique(array_diff($matches[1], $known)));
    }
}
