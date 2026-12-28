<?php

namespace App\Services\BookingEngine;

/**
 * The part of a guest's address that limits count.
 */
class GuestNetwork
{
    /**
     * One home or phone has a whole IPv6 /64 network and can change its address in it at will, so the network counts as one
     * guest address. An IPv4 address written as IPv6 counts as the IPv4 address.
     */
    public static function of(string $guestIp): string
    {
        $packed = inet_pton($guestIp);

        if ($packed === false || strlen($packed) === 4) {
            return $guestIp;
        }

        return str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")
            ? (string) inet_ntop(substr($packed, 12))
            : (string) inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8));
    }
}
