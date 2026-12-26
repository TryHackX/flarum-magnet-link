<?php

namespace TryHackX\MagnetLink\Support;

use Illuminate\Contracts\Cache\Repository;

class HostResolver
{
    private const FOUND_SECONDS = 300;
    private const FAILED_SECONDS = 60;

    public function __construct(private Repository $cache)
    {
    }

    /**
     * @return string|null the one address to connect to, null when there is none or when any of them is not public
     */
    public function resolve(string $host, bool $allowPrivate = false): ?string
    {
        $host = strtolower(trim($host, '[]'));

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $allowPrivate || PublicIp::isPublic($host) ? $host : null;
        }

        $key = 'tryhackx-magnet-link.dns.'.($allowPrivate ? 'any.' : '').sha1($host);
        $known = $this->cache->get($key);

        if (is_string($known)) {
            return $known === '' ? null : $known;
        }

        $addresses = $this->addresses($host);
        $allowed = $addresses !== [] && ($allowPrivate || array_filter($addresses, PublicIp::isPublic(...)) === $addresses);
        $address = $allowed ? $addresses[0] : null;

        $this->cache->put($key, (string) $address, $addresses === [] ? self::FAILED_SECONDS : self::FOUND_SECONDS);

        return $address;
    }

    /**
     * @return list<string>
     */
    public function addresses(string $host): array
    {
        return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($host === '' ? [] : $this->lookup($host));
    }

    /**
     * @return list<string>
     */
    protected function lookup(string $host): array
    {
        $addresses = @gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            $addresses[] = $record['ipv6'] ?? '';
        }

        return array_values(array_filter($addresses));
    }
}
