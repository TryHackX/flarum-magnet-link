<?php

namespace TryHackX\MagnetLink\Support;

use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\OwnTracker;

class MyTracker
{
    private const PREFIX = 'tryhackx-magnet-link.';

    /** @var list<string>|null */
    private ?array $hosts = null;

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    /**
     * @param array<string, mixed>|null $state statistics of the magnet
     */
    public function hidesDetails(MagnetLink $magnet, ?array $state): bool
    {
        return $this->settings->get(self::PREFIX.'info_only_mine')
            && ! in_array(OwnTracker::NAME, $state['sources'] ?? [], true)
            && array_intersect(array_map(self::host(...), $magnet->getTrackers()), $this->hosts()) === [];
    }

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return $this->hosts ??= $this->typed('my_tracker_hosts') ?: $this->found();
    }

    /**
     * @return list<string> what the other settings say about the tracker
     */
    public function found(): array
    {
        $own = array_filter($this->typed('own_tracker'), fn (string $host): bool => $host !== 'localhost' && ! str_starts_with($host, '127.') && $host !== '[::1]');

        return array_values(array_unique([
            ...$own,
            ...self::split((string) $this->settings->get('tryhackx-homepage-blocks.whitelist_tracker_hosts')),
            ...self::split((string) strtok((string) $this->settings->get(self::PREFIX.'info_url_pattern'), '{')),
        ]));
    }

    /**
     * @return list<string>
     */
    private function typed(string $name): array
    {
        return self::split((string) $this->settings->get(self::PREFIX.$name));
    }

    /**
     * @return list<string>
     */
    private static function split(string $text): array
    {
        return array_values(array_unique(array_filter(array_map(self::host(...), preg_split('/[\s,;]+/', $text) ?: []))));
    }

    private static function host(string $address): string
    {
        return preg_match('~^(?:[a-z]+://)?(?:[^/?#@]*@)?(\[[^\]]+\]|[^/?#:\s]+)~i', trim($address), $match) === 1 ? strtolower(rtrim($match[1], '.')) : '';
    }
}
