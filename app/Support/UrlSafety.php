<?php

namespace App\Support;

/**
 * SSRF protection for outbound webhook URLs.
 *
 * Rejects URLs that point at localhost, private, link-local, or otherwise
 * reserved IP ranges — resolving hostnames to their IPs first so that a public
 * name pointing at 127.0.0.1 is still blocked. Private targets are permitted
 * only when explicitly enabled via config (local development, e.g. reaching a
 * mock receiver).
 */
class UrlSafety
{
    public static function isAllowed(string $url): bool
    {
        if (config('coldchain.webhooks.allow_private_urls', false)) {
            return true;
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            return false;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return false;
        }

        $host = $parts['host'];

        if (strtolower($host) === 'localhost') {
            return false;
        }

        // Collect candidate IPs: the host itself if it is a literal, otherwise
        // every address it resolves to (v4 + v6).
        $ips = [];

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            foreach (@dns_get_record($host, DNS_A + DNS_AAAA) ?: [] as $record) {
                $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
            }

            $resolved = @gethostbynamel($host);
            if ($resolved) {
                $ips = array_merge($ips, $resolved);
            }
        }

        $ips = array_filter(array_unique($ips));

        // A name that resolves to nothing is treated as unsafe.
        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return false;
            }
        }

        return true;
    }

    protected static function isPublicIp(string $ip): bool
    {
        return (bool) filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );
    }
}
