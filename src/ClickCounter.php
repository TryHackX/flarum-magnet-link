<?php

namespace TryHackX\MagnetLink;

use Carbon\Carbon;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;
use TryHackX\MagnetLink\Model\MagnetBan;
use TryHackX\MagnetLink\Model\MagnetClick;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\IntSetting;
use TryHackX\MagnetLink\Support\MagnetTags;

class ClickCounter
{
    public function __construct(private SettingsRepositoryInterface $settings, private Repository $cache, private PostClicks $clicks)
    {
    }

    /**
     * @return bool whether this click has been counted
     */
    public function count(MagnetLink $magnet, ?int $postId, User $actor, string $ip): bool
    {
        if (! $this->settings->get('tryhackx-magnet-link.click_tracking') || $this->banned($ip)) {
            return false;
        }

        $lock = 'tryhackx-magnet-link.click.'.sha1($magnet->id.'|'.$ip);

        if (! $this->cache->add($lock, 1, 5)) {
            return false;
        }

        try {
            if (MagnetClick::hasRecentClick($magnet->id, $ip, $this->number('self_interval', 1)) || $this->tooMany($ip)) {
                return false;
            }

            $now = Carbon::now();

            MagnetClick::query()->insert(['magnet_link_id' => $magnet->id, 'ip_address' => $ip, 'user_id' => $actor->isGuest() ? null : $actor->id, 'post_id' => $postId, 'click_time' => $now]);
            $magnet->increment('click_count');

            if ($postId !== null) {
                $this->clicks->add($postId, $magnet->id, 1, $now);
            }

            return true;
        } finally {
            $this->cache->forget($lock);
        }
    }

    /**
     * @return int|null the post, when the person sees it and it has this magnet
     */
    public function postOf(MagnetLink $magnet, ?int $postId, User $actor): ?int
    {
        $post = $postId === null ? null : Post::whereVisibleTo($actor)->find($postId);

        return $post !== null && in_array($magnet->token, MagnetTags::tokens((string) $post->getRawOriginal('content')), true) ? $postId : null;
    }

    private function banned(string $ip): bool
    {
        return $this->settings->get('tryhackx-magnet-link.ban_enabled') && MagnetBan::isBanned($ip, $this->number('ban_time', 20));
    }

    private function tooMany(string $ip): bool
    {
        $most = $this->number('ban_interval_count', 100);

        if (! $this->settings->get('tryhackx-magnet-link.ban_enabled') || $most < 1 || MagnetClick::countRecentClicks($ip, $this->number('ban_interval', 10)) < $most) {
            return false;
        }

        MagnetBan::banIp($ip);

        return true;
    }

    private function number(string $setting, int $default): int
    {
        return IntSetting::get($this->settings, 'tryhackx-magnet-link.'.$setting, $default);
    }
}
