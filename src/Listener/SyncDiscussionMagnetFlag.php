<?php

namespace TryHackX\MagnetLink\Listener;

use Flarum\Post\CommentPost;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;

class SyncDiscussionMagnetFlag
{
    public function handle(Posted|Revised $event): void
    {
        self::sync($event->post);
    }

    public static function sync(CommentPost $post): void
    {
        $discussion = $post->discussion;
        if (! $discussion) {
            return;
        }

        $isFirst = ((int) $discussion->first_post_id === (int) $post->id) || ((int) $post->number === 1);
        if (! $isFirst) {
            return;
        }

        $xml = (string) $post->getRawOriginal('content');
        $has = stripos($xml, '<MAGNET') !== false;

        if ((bool) $discussion->has_magnet_links !== $has) {
            $discussion->has_magnet_links = $has;
            $discussion->save();
        }
    }
}
