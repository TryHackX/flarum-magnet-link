<?php

namespace TryHackX\MagnetLink\Stats;

use Flarum\Settings\SettingsRepositoryInterface;
use Scrapeer\ScraperViaFix;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\HostResolver;
use TryHackX\MagnetLink\Support\IntSetting;
use TryHackX\MagnetLink\Support\MagnetTags;
use TryHackX\MagnetLink\Support\PublicIp;

class TrackerCheck
{
    private const MOST = 5;

    public function __construct(private SettingsRepositoryInterface $settings, private HostResolver $hosts, private TrackerList $list, private OwnTracker $own)
    {
    }

    /**
     * @param string $text a magnet link or the address of a tracker
     * @return list<Row>
     */
    public function check(string $text): array
    {
        $hash = MagnetTags::hash($text);
        $trackers = $hash === null ? [$text] : array_values(array_filter([$this->own->address(), ...(new MagnetLink(['magnet_uri' => $text]))->getTrackers()]));

        return array_map(fn (string $tracker): array => $this->one(trim($tracker), $hash ?? $this->someHash($tracker)), array_slice($trackers, 0, self::MOST));
    }

    /**
     * @return Row
     */
    private function one(string $tracker, string $hash): array
    {
        $scheme = strtolower((string) parse_url($tracker, PHP_URL_SCHEME));
        $host = TrackerList::hostOf($tracker);
        $row = ['tracker' => mb_substr($tracker, 0, 200), 'problem' => null, 'detail' => null, 'addresses' => [], 'ms' => null];
        $needs = $scheme === 'udp' ? 'sockets' : 'curl';

        if ($host === null || ! in_array($scheme, ['http', 'https', 'udp'], true)) {
            return ['problem' => 'unsupported'] + $row;
        }

        $own = $tracker === $this->own->address();
        $private = $own || $this->settings->get('tryhackx-magnet-link.allow_private_trackers');
        $row['addresses'] = $this->hosts->addresses($host);

        $problem = match (true) {
            ! extension_loaded($needs) => 'no_'.$needs,
            ! $own && $scheme === 'udp' && $this->settings->get('tryhackx-magnet-link.http_only') => 'udp_off',
            ! $own && ! $this->list->allows($host) => 'not_on_list',
            $row['addresses'] === [] => 'unknown_host',
            ! $private && array_filter($row['addresses'], PublicIp::isPublic(...)) !== $row['addresses'] => 'private',
            default => null,
        };

        if ($problem !== null) {
            return ['problem' => $problem] + $row;
        }

        $hash = strtolower(substr($hash, 0, 40));
        $start = hrtime(true);

        try {
            $state = (new ScraperViaFix(fn (string $name): ?string => $name === $host ? $row['addresses'][0] : $this->hosts->resolve($name, (bool) $private)))
                ->scrape([$hash], $tracker, max(1, min(10, IntSetting::get($this->settings, 'tryhackx-magnet-link.tracker_timeout', 2))));
        } catch (\Throwable $e) {
            return ['problem' => 'silent', 'detail' => mb_substr($e->getMessage(), 0, 200)] + $row;
        }

        $row['ms'] = (int) round((hrtime(true) - $start) / 1e6);

        return isset($state[$hash]) && array_sum($state[$hash]) > 0 ? $state[$hash] + $row : ['problem' => 'unknown_torrent'] + $row;
    }

    private function someHash(string $tracker): string
    {
        $known = MagnetLink::query()->orderByDesc('click_count');
        $host = (string) TrackerList::hostOf($tracker);

        return (clone $known)->where('magnet_uri', 'like', '%'.$host.'%')->value('info_hash') ?? $known->value('info_hash') ?? str_repeat('0', 40);
    }
}
