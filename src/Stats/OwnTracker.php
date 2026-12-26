<?php

namespace TryHackX\MagnetLink\Stats;

use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;
use Scrapeer\Scraper;
use Scrapeer\ScraperViaFix;
use TryHackX\MagnetLink\Support\HostResolver;
use TryHackX\MagnetLink\Support\IntSetting;

class OwnTracker
{
    public const NAME = '@own';

    private const AT_ONCE = 40;
    private const PAUSE_SECONDS = 60;
    private const PAUSE = 'tryhackx-magnet-link.own-tracker-silent';

    public function __construct(
        private SettingsRepositoryInterface $settings,
        private Repository $cache,
        private HostResolver $hosts,
        private LoggerInterface $logger,
    ) {
    }

    public function address(): ?string
    {
        $address = trim((string) $this->settings->get('tryhackx-magnet-link.own_tracker'));

        return preg_match('#^(?:https?|udp)://[^/\s]+#i', $address) === 1 ? $address : null;
    }

    /**
     * @param array<int, string> $hashes
     * @return array<string, array{seeders: int, leechers: int, completed: int}> only the torrents that somebody shares or downloads there
     */
    public function ask(array $hashes): array
    {
        $address = $this->address();

        if ($address === null || $hashes === [] || $this->cache->get(self::PAUSE)) {
            return [];
        }

        $found = [];

        foreach (array_chunk(array_values(array_unique($hashes)), self::AT_ONCE) as $part) {
            try {
                $found += $this->engine()->scrape($part, $address, max(1, min(2, IntSetting::get($this->settings, 'tryhackx-magnet-link.tracker_timeout', 2))));
            } catch (\Throwable $e) {
                $this->logger->warning('[magnet-link] own tracker: '.$e->getMessage());
                $this->cache->put(self::PAUSE, 1, self::PAUSE_SECONDS);

                break;
            }
        }

        return array_filter($found, fn (array $state): bool => $state['seeders'] + $state['leechers'] > 0);
    }

    protected function engine(): Scraper
    {
        return new ScraperViaFix(fn (string $host): ?string => $this->hosts->resolve($host, true));
    }
}
