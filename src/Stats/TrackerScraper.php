<?php

namespace TryHackX\MagnetLink\Stats;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;
use Scrapeer\Scraper;
use Scrapeer\ScraperViaFix;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\HostResolver;
use TryHackX\MagnetLink\Support\IntSetting;

class TrackerScraper
{
    public const DEFAULT_SLOTS = 4;
    private const MOST_SLOTS = 32;
    private const MOST_LOOKED_AT = 25;
    private const FAILURE_SECONDS = 30;

    private const MESSAGES = [
        'busy' => 'Tracker statistics are busy, try again in a moment',
        'no_trackers' => 'Magnet link contains no trackers',
        'no_http_trackers' => 'No usable trackers available',
        'no_response' => 'No tracker responded',
        'no_peers' => 'Trackers answered, but nobody is sharing this right now',
        'not_checked' => 'There was no time to ask the trackers',
    ];

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected Repository $cache,
        protected TrackerList $trackers,
        protected HostResolver $hosts,
        protected OwnTracker $own,
        protected LastState $last,
        protected LoggerInterface $logger,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('tryhackx-magnet-link.scraper_enabled');
    }

    /**
     * @param iterable<MagnetLink> $magnets
     * @param bool $again ask also when the answer is still in the cache
     * @return array<int, State> by magnet id
     */
    public function known(iterable $magnets, ScrapeLimits $limits, bool $again = false): array
    {
        $known = $unknown = [];

        foreach ($this->enabled() ? $magnets : [] as $magnet) {
            $state = $again ? null : $this->cached($magnet, $limits);
            $state === null ? $unknown[$magnet->id] = $magnet : $known[$magnet->id] = $this->orLast($magnet, $state);
        }

        $known += $this->fromOwnTracker($unknown, $limits);

        foreach (array_diff_key($unknown, $known) as $id => $magnet) {
            $state = $this->trackers->of($magnet) ? $this->last->of($magnet) : $this->orLast($magnet, $this->nobodyToAsk($magnet));

            if ($state !== null) {
                $known[$id] = $state;
            }
        }

        return $known;
    }

    /**
     * @param array<int, MagnetLink> $magnets
     * @return array<int, State> by magnet id, empty when statistics are switched off
     */
    public function all(array $magnets, ScrapeLimits $limits): array
    {
        $states = $this->known($magnets, $limits);

        foreach ($this->enabled() ? $magnets : [] as $magnet) {
            if (! isset($states[$magnet->id]) || (! empty($states[$magnet->id]['stale']) && ! isset($states[$magnet->id]['error_type']))) {
                $states[$magnet->id] = $this->orLast($magnet, $this->fromTrackers($magnet, $limits));
            }
        }

        return $states;
    }

    /**
     * @param bool $again ask also when the answer is still in the cache
     * @return State|null null when statistics are switched off
     */
    public function state(MagnetLink $magnet, ScrapeLimits $limits, bool $again = false): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $cached = $this->cached($magnet, $limits);

        return $this->orLast($magnet, $cached !== null && ! $again
            ? $cached
            : $this->fromOwnTracker([$magnet->id => $magnet], $limits)[$magnet->id] ?? $this->fromTrackers($magnet, $limits));
    }

    public function statsKey(MagnetLink $magnet, ScrapeLimits $limits): string
    {
        return 'tryhackx-magnet-link.scrape.'.sha1(implode('|', [
            $magnet->info_hash,
            $this->own->address() ?? '',
            $this->settings->get('tryhackx-magnet-link.display_type'),
            (int) $this->settings->get('tryhackx-magnet-link.check_all'),
            (int) $this->settings->get('tryhackx-magnet-link.allow_private_trackers'),
            $limits->trackers,
            $limits->timeout,
            ...$this->trackers->of($magnet),
        ]));
    }

    /**
     * @param State $state
     * @return State
     */
    private function orLast(MagnetLink $magnet, array $state): array
    {
        $silent = ! $state['success'] && $state['error_type'] !== 'no_peers';
        $last = $silent ? $this->last->of($magnet) : null;

        return $last === null ? $state : $last + ['error_type' => $state['error_type'], 'message' => $state['message']];
    }

    /**
     * @return State|null
     */
    private function cached(MagnetLink $magnet, ScrapeLimits $limits): ?array
    {
        $state = $this->cacheSeconds() > 0 ? $this->cache->get($this->statsKey($magnet, $limits)) : null;

        return is_array($state) && ($state['success'] || ($state['budget'] ?? $limits->seconds) >= $limits->seconds - 1) ? $state : null;
    }

    /**
     * @param array<int, MagnetLink> $magnets
     * @return array<int, State>
     */
    private function fromOwnTracker(array $magnets, ScrapeLimits $limits): array
    {
        $hash = fn (MagnetLink $magnet): string => strtolower(substr($magnet->info_hash, 0, 40));
        $found = $this->own->ask(array_map($hash, $magnets));
        $states = [];

        foreach ($magnets as $id => $magnet) {
            if (isset($found[$hash($magnet)])) {
                $states[$id] = $this->success([$found[$hash($magnet)]], [OwnTracker::NAME]);
                $this->cache($magnet, $limits, $states[$id]);
            }
        }

        $this->last->keep($magnets, $states);

        return $states;
    }

    /**
     * @return State
     */
    private function fromTrackers(MagnetLink $magnet, ScrapeLimits $limits): array
    {
        $trackers = $this->trackers->of($magnet);

        if (! $trackers) {
            return $this->nobodyToAsk($magnet);
        }

        $slot = $this->takeSlot();

        if ($slot === false) {
            return $this->failure('busy');
        }

        try {
            $state = $this->ask($magnet, $trackers, $limits);
            $this->cache($magnet, $limits, $state);
            $this->useful($state) ? $this->last->keep([$magnet->id => $magnet], [$magnet->id => $state]) : $this->last->noteSilence($magnet);

            return $state;
        } finally {
            $slot?->release();
        }
    }

    /**
     * @return State
     */
    private function nobodyToAsk(MagnetLink $magnet): array
    {
        return $this->failure($magnet->getTrackers() === [] ? 'no_trackers' : 'no_http_trackers');
    }

    /**
     * @param list<string> $trackers
     * @return State
     */
    private function ask(MagnetLink $magnet, array $trackers, ScrapeLimits $limits): array
    {
        $allowPrivate = (bool) $this->settings->get('tryhackx-magnet-link.allow_private_trackers');
        $all = (bool) $this->settings->get('tryhackx-magnet-link.check_all');
        $hash = strtolower(substr($magnet->info_hash, 0, 40));
        $rows = $sources = [];
        $asked = $answered = 0;
        $late = false;

        foreach (array_slice($trackers, 0, self::MOST_LOOKED_AT) as $tracker) {
            $host = (string) TrackerList::hostOf($tracker);
            $late = $limits->secondsLeft() < 1;

            if ($late || $asked >= $limits->trackers) {
                break;
            }

            if ($this->hosts->resolve($host, $allowPrivate) === null) {
                continue;
            }

            $late = $limits->secondsLeft() < 1;

            if ($late) {
                break;
            }

            $asked++;

            try {
                $row = $this->engine($allowPrivate)->scrape([$hash], $tracker, min($limits->timeout, (int) ceil($limits->secondsLeft())))[$hash] ?? [];
            } catch (\Throwable $e) {
                $this->logger->debug('[magnet-link] '.$tracker.': '.$e->getMessage());

                continue;
            }

            $answered++;

            if (array_sum($row) > 0) {
                $rows[] = $row;
                $sources[] = $host;

                if (! $all) {
                    break;
                }
            }
        }

        return match (true) {
            $rows !== [] => $this->success($rows, $sources),
            $answered > 0 => $this->failure('no_peers') + ['checked_at' => Carbon::now()->toIso8601String()],
            $asked > 0 => $this->failure('no_response') + ['budget' => $limits->seconds],
            default => $this->failure($late ? 'not_checked' : 'no_http_trackers'),
        };
    }

    protected function engine(bool $allowPrivate): Scraper
    {
        $engine = new ScraperViaFix(fn (string $host): ?string => $this->trackers->allows($host) ? $this->hosts->resolve($host, $allowPrivate) : null);
        $engine->set_max_redirects(max(0, min(5, IntSetting::get($this->settings, 'tryhackx-magnet-link.scraper_max_redirects', 0))));

        return $engine;
    }

    /**
     * @param State $state
     */
    private function cache(MagnetLink $magnet, ScrapeLimits $limits, array $state): void
    {
        $seconds = $this->cacheSeconds();
        $key = $this->statsKey($magnet, $limits);
        $useful = $this->useful($state);
        $better = ! $useful && ($this->cache->get($key)['success'] ?? false);

        if ($seconds > 0 && ! $better && ($state['error_type'] ?? '') !== 'not_checked') {
            $this->cache->put($key, $state, $useful ? $seconds : min($seconds, self::FAILURE_SECONDS));
        }
    }

    /**
     * @param State $state
     */
    private function useful(array $state): bool
    {
        return $state['success'] || $state['error_type'] === 'no_peers';
    }

    private function cacheSeconds(): int
    {
        return $this->settings->get('tryhackx-magnet-link.cache_enabled') ? max(0, IntSetting::get($this->settings, 'tryhackx-magnet-link.cache_ttl', 300)) : 0;
    }

    /**
     * @return Lock|null|false the slot to release later, null when this cache has no locks, false when all slots are taken
     */
    private function takeSlot(): Lock|null|false
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return null;
        }

        $slots = min(self::MOST_SLOTS, IntSetting::get($this->settings, 'tryhackx-magnet-link.scrape_max_concurrent', self::DEFAULT_SLOTS));
        $slots = $slots > 0 ? $slots : self::DEFAULT_SLOTS;
        $first = random_int(0, $slots - 1);

        try {
            for ($i = 0; $i < $slots; $i++) {
                $lock = $store->lock('tryhackx-magnet-link.scrape-slot.'.($first + $i) % $slots, ScrapeLimits::MOST_SECONDS + 10);

                if ($lock->get()) {
                    return $lock;
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return false;
    }

    /**
     * @param list<array{seeders: int, leechers: int, completed: int}> $rows
     * @param list<string> $sources
     * @return State
     */
    private function success(array $rows, array $sources): array
    {
        $most = fn (string $name): int => (int) max(array_column($rows, $name));
        $mean = fn (string $name): int => (int) round(array_sum(array_column($rows, $name)) / count($rows));
        $how = $this->settings->get('tryhackx-magnet-link.display_type') ?: 'average';

        return [
            'success' => true,
            'seeders' => $how === 'max_all' ? $most('seeders') : $mean('seeders'),
            'leechers' => $how === 'max_all' ? $most('leechers') : $mean('leechers'),
            'completed' => $how === 'average' ? $mean('completed') : $most('completed'),
            'checked_at' => Carbon::now()->toIso8601String(),
            'sources' => $sources,
        ];
    }

    /**
     * @return State
     */
    private function failure(string $type): array
    {
        return ['success' => false, 'error_type' => $type, 'message' => self::MESSAGES[$type]];
    }
}
