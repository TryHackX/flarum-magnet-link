<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Cards;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Stats\RefreshLimiter;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerScraper;
use TryHackX\MagnetLink\Support\ClientIp;

class InfoController extends MagnetController
{
    public function __construct(
        SettingsRepositoryInterface $settings,
        MagnetAccess $access,
        protected Cards $cards,
        protected TrackerScraper $scraper,
        protected RefreshLimiter $limiter,
    ) {
        parent::__construct($settings, $access);
    }

    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $params = $request->getQueryParams();
        $magnet = $this->magnet(Arr::get($params, 'token'));
        $limits = ScrapeLimits::forTopic($this->settings);
        $refused = null;
        $again = ! empty($params['refresh']);

        if ($again) {
            $key = $this->scraper->statsKey($magnet, $limits);
            $check = $this->limiter->tryConsume($key, ClientIp::of($request));
            $again = $check['allowed'];
            $refused = $again ? null : ['limited' => true, 'reason' => $check['reason'], 'retry_after' => $check['retry_after']];
        }

        $state = $this->scraper->state($magnet, $limits, $again);

        if ($again && ($state['error_type'] ?? null) === 'busy') {
            $this->limiter->refund($key, ClientIp::of($request));
        }

        $post = self::postId(Arr::get($params, 'post_id'));

        return $this->cards->of([[$magnet, $post]], [$magnet->id => $state], $actor)[0]
            + ['list_seeders' => (object) $this->cards->listSeeders([$post], $actor)]
            + ($refused === null ? [] : ['refresh' => $refused]);
    }
}
