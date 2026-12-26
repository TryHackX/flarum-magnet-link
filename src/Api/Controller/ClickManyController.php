<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Post\Post;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\ClickCounter;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\ClientIp;
use TryHackX\MagnetLink\Support\MagnetTags;

class ClickManyController extends MagnetController
{
    private const MOST = 50;

    public function __construct(SettingsRepositoryInterface $settings, MagnetAccess $access, protected ClickCounter $counter)
    {
        parent::__construct($settings, $access);
    }

    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $this->needs('copy_all_enabled', 'Copying all magnets is switched off');

        $post = Post::whereVisibleTo($actor)->find(self::postId(self::body($request, 'post_id')));

        if ($post === null) {
            throw new MagnetProblem('not_found', 'Post not found', 404);
        }

        $tokens = MagnetTags::tokens((string) $post->getRawOriginal('content'));
        $magnets = MagnetLink::query()->whereIn('token', $tokens)->get()->sortBy(fn (MagnetLink $magnet) => array_search($magnet->token, $tokens, true))->take(self::MOST);
        $ip = ClientIp::of($request);
        $links = [];

        foreach ($magnets as $magnet) {
            $this->counter->count($magnet, (int) $post->id, $actor, $ip);
            $links[] = ['token' => $magnet->token, 'magnet_uri' => $magnet->magnet_uri, 'click_count' => $magnet->click_count];
        }

        return ['magnets' => $links];
    }
}
