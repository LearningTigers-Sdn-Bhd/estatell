<?php

namespace App\Services\BookingEngine;

use App\Models\Property;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Stops anyone from guessing bookings at one property, with the same three counters as `ConciergeLookupLockout`:
 *
 * 1. Failures per guest address.
 * 2. Failures per number typed, so guesses spread over many addresses still lock that number.
 * 3. Bookings found per guest address. Our references run in order, so a scan with a real name or email finds bookings, and
 *    the refund of a found lookup would never slow it.
 *
 * Every lookup takes its attempts before it runs (atomic increments, so parallel requests cannot slip past a limit). A
 * lookup that finds a booking gives its failure attempts back, and never resets the failures. Once locked out, every lookup
 * answers the same, so the answer says nothing about whether a booking exists. It does not touch the booking or the emailed
 * link. The keys hold only hashes. See docs/29-booking-engine/02-api.md#find-a-booking.
 */
class BookingLookupLockout
{
    public const int MAX_FAILURES = 10;

    public const int DECAY_SECONDS = 300;

    public const int MAX_FAILURES_PER_REFERENCE = 5;

    public const int REFERENCE_DECAY_SECONDS = 900;

    public const int MAX_FOUND = 15;

    public const int FOUND_DECAY_SECONDS = 600;

    /**
     * Take an attempt. False when the address or the number typed is locked out. A locked out address does not use up the
     * number's attempts, so it cannot keep a guest's booking locked.
     */
    public function attempt(Property $property, string $guestIp, string $reference): bool
    {
        return RateLimiter::attempts($this->foundKey($property, $guestIp)) < self::MAX_FOUND
            && RateLimiter::hit($this->addressKey($property, $guestIp), self::DECAY_SECONDS) <= self::MAX_FAILURES
            && RateLimiter::hit($this->referenceKey($property, $reference), self::REFERENCE_DECAY_SECONDS) <= self::MAX_FAILURES_PER_REFERENCE;
    }

    /**
     * The seconds until every counter that is locked now opens again.
     */
    public function retryAfter(Property $property, string $guestIp, string $reference): int
    {
        $limits = [
            [$this->foundKey($property, $guestIp), self::MAX_FOUND],
            [$this->addressKey($property, $guestIp), self::MAX_FAILURES],
            [$this->referenceKey($property, $reference), self::MAX_FAILURES_PER_REFERENCE],
        ];

        return max(array_map(fn (array $limit): int => RateLimiter::attempts($limit[0]) >= $limit[1] ? RateLimiter::availableIn($limit[0]) : 0, $limits));
    }

    /**
     * Count a lookup that found a booking, and give its failure attempts back. False when parallel lookups took the address
     * past its limit of found bookings.
     */
    public function found(Property $property, string $guestIp, string $reference): bool
    {
        $this->refund($this->addressKey($property, $guestIp), self::DECAY_SECONDS);
        $this->refund($this->referenceKey($property, $reference), self::REFERENCE_DECAY_SECONDS);

        return RateLimiter::hit($this->foundKey($property, $guestIp), self::FOUND_DECAY_SECONDS) <= self::MAX_FOUND;
    }

    /**
     * It never takes the count below zero: if the window ran out since the attempt, `RateLimiter::decrement` would recreate
     * the counter at -1 and hand out extra attempts.
     */
    private function refund(string $key, int $decaySeconds): void
    {
        if (RateLimiter::attempts($key) > 0) {
            RateLimiter::decrement($key, $decaySeconds);
        }
    }

    private function addressKey(Property $property, string $guestIp): string
    {
        return 'booking-lookup-failures:'.$property->id.':'.$this->hash($this->network($guestIp));
    }

    /**
     * Every spelling the lookup reads as one number must share one counter, or each spelling gets five more attempts. So
     * case, spaces and channel prefixes are ignored. Upper case comes first because the short code is matched in upper case,
     * where a letter such as "ı" becomes a plain "I".
     */
    private function referenceKey(Property $property, string $reference): string
    {
        return 'booking-lookup-reference:'.$property->id.':'.$this->hash((string) preg_replace('/^(?:[a-z]+-)+/', '', mb_strtolower(mb_strtoupper(trim($reference)))));
    }

    private function foundKey(Property $property, string $guestIp): string
    {
        return 'booking-lookup-found:'.$property->id.':'.$this->hash($this->network($guestIp));
    }

    /**
     * One home or phone has a whole IPv6 /64 network and can change its address in it at will, so the network counts as one
     * guest address. An IPv4 address written as IPv6 counts as the IPv4 address.
     */
    private function network(string $guestIp): string
    {
        $packed = inet_pton($guestIp);

        if ($packed === false || strlen($packed) === 4) {
            return $guestIp;
        }

        return str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")
            ? (string) inet_ntop(substr($packed, 12))
            : (string) inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8));
    }

    private function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
