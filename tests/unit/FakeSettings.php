<?php

namespace TryHackX\MagnetLink\Tests\unit;

use Flarum\Settings\SettingsRepositoryInterface;

class FakeSettings implements SettingsRepositoryInterface
{
    private const DEFAULTS = [
        'scraper_enabled' => '1', 'cache_enabled' => '1', 'cache_ttl' => '300', 'display_type' => 'average', 'check_all' => '',
        'click_tracking' => '1', 'ban_enabled' => '1', 'token_scheme' => '2', 'token_salt' => 'salt',
    ];

    private array $values = [];

    public function __construct(array $values = [])
    {
        foreach ($values + self::DEFAULTS as $name => $value) {
            $this->values['tryhackx-magnet-link.'.$name] = $value;
        }
    }

    public function all(): array
    {
        return $this->values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    public function delete(string $keyLike): void
    {
        unset($this->values[$keyLike]);
    }
}
