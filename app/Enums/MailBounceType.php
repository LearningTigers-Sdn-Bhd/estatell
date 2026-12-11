<?php

namespace App\Enums;

/**
 * How a bounced message bounced, from MillionSend's `data.bounce.type`. Only `Permanent` is a hard bounce: the address
 * does not exist and MillionSend suppresses it. The others mean SES gave up after retrying (a full mailbox, a domain
 * that never resolves). See docs/04-notifications/03-mail-log.md.
 */
enum MailBounceType: string
{
    case Permanent = 'permanent';
    case Transient = 'transient';
    case Undetermined = 'undetermined';

    /**
     * The type from MillionSend's payload (`Permanent`, `Transient`, `Undetermined`), or null for anything else.
     */
    public static function fromProvider(mixed $type): ?self
    {
        return is_string($type) ? self::tryFrom(strtolower($type)) : null;
    }
}
