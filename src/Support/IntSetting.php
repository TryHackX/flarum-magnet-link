<?php

namespace TryHackX\MagnetLink\Support;

use Flarum\Settings\SettingsRepositoryInterface;

final class IntSetting
{
    public static function get(SettingsRepositoryInterface $settings, string $key, int $default): int
    {
        $value = $settings->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }
}
