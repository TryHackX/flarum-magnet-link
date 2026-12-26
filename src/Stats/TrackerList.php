<?php

namespace TryHackX\MagnetLink\Stats;

use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\MagnetLink\Model\MagnetLink;

class TrackerList
{
    private const PORTS = ['http' => 80, 'https' => 443, 'udp' => 80];
    private const MOST_HOSTS = 200;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /**
     * @return list<string> addresses that may be asked, each once and the preferred ones first
     */
    public function of(MagnetLink $magnet): array
    {
        $schemes = $this->settings->get('tryhackx-magnet-link.http_only') ? ['http', 'https'] : ['http', 'https', 'udp'];
        $found = [];

        foreach ($magnet->getTrackers() as $tracker) {
            $parts = parse_url(trim($tracker)) ?: [];
            $scheme = strtolower($parts['scheme'] ?? '');
            $host = strtolower($parts['host'] ?? '');

            if ($host === '' || ! in_array($scheme, $schemes, true) || ! $this->allows($host)) {
                continue;
            }

            $address = $scheme.'://'.$host.':'.($parts['port'] ?? self::PORTS[$scheme]).($scheme === 'udp' ? '' : $parts['path'] ?? '');
            $found[$address] ??= $address.($scheme === 'udp' || ! isset($parts['query']) ? '' : '?'.$parts['query']);
        }

        return $this->preferredFirst(array_values($found));
    }

    public function allows(string $host): bool
    {
        $allowed = $this->hosts('scraper_host_allowlist');

        return $allowed === [] || in_array(self::hostOf($host), $allowed, true);
    }

    public static function hostOf(string $address): ?string
    {
        $address = trim($address);
        $host = $address === '' ? null : parse_url(str_contains($address, '://') ? $address : '//'.ltrim($address, '/'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower(trim($host, '[]')) : null;
    }

    /**
     * @param list<string> $trackers
     * @return list<string>
     */
    private function preferredFirst(array $trackers): array
    {
        $places = array_flip($this->hosts('priority_trackers'));
        $place = fn (string $tracker): int => $places[self::hostOf($tracker)] ?? PHP_INT_MAX;

        usort($trackers, fn (string $a, string $b): int => $place($a) <=> $place($b));

        return $trackers;
    }

    /**
     * @return list<string>
     */
    private function hosts(string $setting): array
    {
        $lines = preg_split('/\R/', (string) $this->settings->get('tryhackx-magnet-link.'.$setting)) ?: [];

        return array_slice(array_values(array_unique(array_filter(array_map(self::hostOf(...), $lines)))), 0, self::MOST_HOSTS);
    }
}
