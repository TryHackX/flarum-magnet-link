<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\MagnetReparser;

class ReparseController extends AdminController
{
    private const MOST = 2000;
    private const EXAMPLES = 20;

    public function __construct(private MagnetReparser $reparser)
    {
    }

    protected function answer(ServerRequestInterface $request): array
    {
        if ($this->reparser->countPending() > self::MOST) {
            throw new MagnetProblem('too_many_use_cli', 'Too many posts for one request, run on the server: php flarum magnet:reparse', 422);
        }

        $topics = [];
        $count = $this->reparser->reparse((bool) Arr::get((array) $request->getParsedBody(), 'dry_run'), function ($post) use (&$topics): void {
            if (count($topics) < self::EXAMPLES) {
                $topics[$post->discussion_id] = ['id' => $post->discussion_id, 'title' => (string) $post->discussion?->title];
            }
        });

        return ['count' => $count, 'topics' => array_values($topics)];
    }
}
