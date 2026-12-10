<?php

namespace App\Services\Guests;

use Illuminate\Support\Facades\Cache;

/**
 * Whether a domain can receive email: it has an MX record, or, with none, an A or AAAA record (the implicit MX of
 * RFC 5321). A null MX (RFC 7505) means it takes no mail. The answer is cached for a day per domain. When the lookup
 * itself fails, the domain counts as able to receive mail, so a slow DNS server never stops an email.
 * See docs/38-guest-emails/08-deliverability.md#address-check.
 */
class MailDomainLookup
{
    public const int CACHE_SECONDS = 86400;

    public function acceptsMail(string $domain): bool
    {
        $domain = rtrim(mb_strtolower(trim($domain)), '.');

        if ($domain === '' || ! str_contains($domain, '.')) {
            return false;
        }

        return Cache::remember('mail-domain:'.$domain, self::CACHE_SECONDS, fn (): bool => $this->lookup($domain));
    }

    protected function lookup(string $domain): bool
    {
        $mx = @dns_get_record($domain.'.', DNS_MX);

        if ($mx === false) {
            return true;
        }

        if ($mx !== []) {
            return ! array_all($mx, fn (array $record): bool => in_array($record['target'] ?? '', ['', '.'], true));
        }

        $address = @dns_get_record($domain.'.', DNS_A | DNS_AAAA);

        return $address === false || $address !== [];
    }
}
