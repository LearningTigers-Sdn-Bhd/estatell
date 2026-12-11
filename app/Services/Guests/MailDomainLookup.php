<?php

namespace App\Services\Guests;

use Illuminate\Support\Facades\Cache;

/**
 * Whether a domain can receive email: it has an MX record, or, with none, an A or AAAA record (the implicit MX of
 * RFC 5321). A null MX (RFC 7505) means it takes no mail. "Takes mail" is cached for a day per domain, "takes no
 * mail" for an hour, so a domain that was briefly broken is not refused all day. When the lookup itself fails, the
 * domain counts as able to receive mail and nothing is cached, so a slow DNS server never stops an email.
 * See docs/38-guest-emails/08-deliverability.md#address-check.
 */
class MailDomainLookup
{
    public const int CACHE_SECONDS = 86400;

    public const int NO_MAIL_CACHE_SECONDS = 3600;

    public function acceptsMail(string $domain): bool
    {
        $domain = rtrim(mb_strtolower(trim($domain)), '.');

        if ($domain === '' || ! str_contains($domain, '.')) {
            return false;
        }

        $key = 'mail-domain:'.$domain;
        $cached = Cache::get($key);

        if (is_bool($cached)) {
            return $cached;
        }

        $answer = $this->lookup($domain);

        if ($answer !== null) {
            Cache::put($key, $answer, $answer ? self::CACHE_SECONDS : self::NO_MAIL_CACHE_SECONDS);
        }

        return $answer ?? true;
    }

    /**
     * Whether the domain takes mail, or null when DNS did not answer.
     */
    protected function lookup(string $domain): ?bool
    {
        $mx = @dns_get_record($domain.'.', DNS_MX);

        if ($mx === false) {
            return null;
        }

        if ($mx !== []) {
            return ! array_all($mx, fn (array $record): bool => in_array($record['target'] ?? '', ['', '.'], true));
        }

        $address = @dns_get_record($domain.'.', DNS_A | DNS_AAAA);

        if ($address === false) {
            return null;
        }

        return $address !== [];
    }
}
