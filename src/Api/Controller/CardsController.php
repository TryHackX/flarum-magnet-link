<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Cards;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerScraper;

class CardsController extends MagnetController
{
    private const MOST = 30;

    public function __construct(SettingsRepositoryInterface $settings, MagnetAccess $access, protected Cards $cards, protected TrackerScraper $scraper)
    {
        parent::__construct($settings, $access);
    }

    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $items = array_map(fn (string $item): array => explode('.', $item, 2) + [1 => ''], explode(',', (string) Arr::get($request->getQueryParams(), 'items')));
        $items = array_slice(array_filter($items, fn (array $item): bool => self::isToken($item[0])), 0, self::MOST);
        $magnets = MagnetLink::query()->whereIn('token', array_column($items, 0))->get()->keyBy('token');
        $wanted = [];

        foreach ($items as [$token, $post]) {
            if ($magnet = $magnets->get(strtolower($token))) {
                $wanted[] = [$magnet, self::postId($post)];
            }
        }

        return [
            'cards' => $this->cards->of($wanted, $this->scraper->known($magnets, ScrapeLimits::forTopic($this->settings)), $actor),
            'list_seeders' => (object) $this->cards->listSeeders(array_column($wanted, 1), $actor),
        ];
    }
}
