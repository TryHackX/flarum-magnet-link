<?php

namespace TryHackX\MagnetLink\Stats;

use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Cache\Repository;
use TryHackX\MagnetLink\Support\IntSetting;

class RefreshLimiter
{
    public function __construct(private SettingsRepositoryInterface $settings, private Repository $cache)
    {
    }

    /**
     * @return array{allowed: bool, reason: string|null, retry_after: int}
     */
    public function tryConsume(string $statsKey, string $ip): array
    {
        $now = time();
        $pause = max(0, IntSetting::get($this->settings, 'tryhackx-magnet-link.refresh_cooldown', 30));
        $limit = max(0, IntSetting::get($this->settings, 'tryhackx-magnet-link.refresh_limit_count', 10));
        $window = max(1, IntSetting::get($this->settings, 'tryhackx-magnet-link.refresh_limit_window', 600));
        $until = $pause > 0 ? (int) $this->cache->get($this->pauseKey($statsKey)) : 0;
        $used = $limit > 0 ? $this->used($ip, $now - $window) : [];

        if ($until > $now) {
            return ['allowed' => false, 'reason' => 'cooldown', 'retry_after' => $until - $now];
        }

        if ($limit > 0 && count($used) >= $limit) {
            return ['allowed' => false, 'reason' => 'quota', 'retry_after' => max(1, min($used) + $window - $now)];
        }

        if ($pause > 0) {
            $this->cache->put($this->pauseKey($statsKey), $now + $pause, $pause);
        }

        if ($limit > 0) {
            $this->cache->put($this->quotaKey($ip), [...$used, $now], $window);
        }

        return ['allowed' => true, 'reason' => null, 'retry_after' => 0];
    }

    public function refund(string $statsKey, string $ip): void
    {
        $window = max(1, IntSetting::get($this->settings, 'tryhackx-magnet-link.refresh_limit_window', 600));

        $this->cache->forget($this->pauseKey($statsKey));
        $this->cache->put($this->quotaKey($ip), array_slice($this->used($ip, time() - $window), 0, -1), $window);
    }

    /**
     * @return list<int>
     */
    private function used(string $ip, int $since): array
    {
        $times = $this->cache->get($this->quotaKey($ip));

        return is_array($times) ? array_values(array_filter($times, fn ($time): bool => is_int($time) && $time > $since)) : [];
    }

    private function pauseKey(string $statsKey): string
    {
        return 'tryhackx-magnet-link.refresh-cd.'.sha1($statsKey);
    }

    private function quotaKey(string $ip): string
    {
        return 'tryhackx-magnet-link.refresh-q.'.sha1($ip);
    }
}
