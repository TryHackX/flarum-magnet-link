<?php

namespace TryHackX\MagnetLink\Stats;

use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\MagnetLink\Support\IntSetting;

final class ScrapeLimits
{
    public const MOST_SECONDS = 30;
    private const MOST_TRACKERS = 12;

    public readonly float $deadline;

    public function __construct(public readonly int $seconds, public readonly int $trackers, public readonly int $timeout)
    {
        $this->deadline = microtime(true) + $seconds;
    }

    public static function forTopic(SettingsRepositoryInterface $settings): self
    {
        return self::from(
            IntSetting::get($settings, 'tryhackx-magnet-link.topic_scrape_budget', 15),
            IntSetting::get($settings, 'tryhackx-magnet-link.max_trackers', 0),
            IntSetting::get($settings, 'tryhackx-magnet-link.tracker_timeout', 2),
        );
    }

    public static function forTooltip(SettingsRepositoryInterface $settings): self
    {
        return self::from(
            IntSetting::get($settings, 'tryhackx-magnet-link.tooltip_scrape_budget', 4),
            IntSetting::get($settings, 'tryhackx-magnet-link.tooltip_max_trackers', 0) ?: IntSetting::get($settings, 'tryhackx-magnet-link.max_trackers', 0),
            IntSetting::get($settings, 'tryhackx-magnet-link.tooltip_tracker_timeout', 0) ?: IntSetting::get($settings, 'tryhackx-magnet-link.tracker_timeout', 2),
        );
    }

    public function secondsLeft(): float
    {
        return $this->deadline - microtime(true);
    }

    private static function from(int $seconds, int $trackers, int $timeout): self
    {
        return new self(
            max(2, min(self::MOST_SECONDS, $seconds)),
            $trackers > 0 ? min($trackers, self::MOST_TRACKERS) : self::MOST_TRACKERS,
            $timeout > 0 ? min($timeout, self::MOST_SECONDS) : 2,
        );
    }
}
