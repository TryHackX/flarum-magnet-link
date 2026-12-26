<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\Stats\TrackerCheck;

class CheckTrackerController extends AdminController
{
    public function __construct(private TrackerCheck $check, private Repository $cache)
    {
    }

    protected function answer(ServerRequestInterface $request): array
    {
        $text = trim((string) Arr::get((array) $request->getParsedBody(), 'text'));

        if ($text === '') {
            throw new MagnetProblem('empty', 'Paste a magnet link or the address of a tracker', 422);
        }

        if (! $this->cache->add('tryhackx-magnet-link.check', 1, 5)) {
            throw new MagnetProblem('too_soon', 'One check every 5 seconds', 429);
        }

        return ['trackers' => $this->check->check($text)];
    }
}
