<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\ClickCounter;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Support\ClientIp;

class ClickController extends MagnetController
{
    public function __construct(SettingsRepositoryInterface $settings, MagnetAccess $access, protected ClickCounter $counter)
    {
        parent::__construct($settings, $access);
    }

    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $magnet = $this->magnet(self::body($request, 'token'));
        $postId = $this->counter->postOf($magnet, self::postId(self::body($request, 'post_id')), $actor);
        $counted = $this->counter->count($magnet, $postId, $actor, ClientIp::of($request));

        return ['magnet_uri' => $magnet->magnet_uri, 'click_count' => $magnet->click_count, 'click_recorded' => $counted];
    }
}
