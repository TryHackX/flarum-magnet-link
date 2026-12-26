<?php

namespace TryHackX\MagnetLink;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;

class MagnetAccess
{
    public const OK = 'ok';

    private const MESSAGES = [
        'guest_not_allowed' => 'Guests are not allowed to view magnet links',
        'email_not_confirmed' => 'Please confirm your email to view magnet links',
        'permission_denied' => 'You do not have permission to view magnet links',
    ];

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function of(User $actor): string
    {
        return match (true) {
            $actor->isGuest() => $this->settings->get('tryhackx-magnet-link.guest_visible') ? self::OK : 'guest_not_allowed',
            $this->settings->get('tryhackx-magnet-link.activated_only') && ! $actor->is_email_confirmed => 'email_not_confirmed',
            ! $actor->can('tryhackx-magnet-link.viewMagnetLinks') => 'permission_denied',
            default => self::OK,
        };
    }

    public static function message(string $reason): string
    {
        return self::MESSAGES[$reason];
    }
}
