<?php

namespace TryHackX\MagnetLink\Listener;

use Flarum\Formatter\Formatter;
use Flarum\Settings\Event\Reset;
use Flarum\Settings\Event\Saved;

class RebuildFormatter
{
    public function __construct(private Formatter $formatter)
    {
    }

    public function handle(Saved|Reset $event): void
    {
        $changed = $event instanceof Saved ? array_keys($event->settings) : $event->keys;

        if (in_array('tryhackx-magnet-link.autolink_enabled', $changed, true)) {
            $this->formatter->flush();
        }
    }
}
