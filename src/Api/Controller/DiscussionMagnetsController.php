<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\Cards;
use TryHackX\MagnetLink\MagnetAccess;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerScraper;
use TryHackX\MagnetLink\Support\IntSetting;
use TryHackX\MagnetLink\Support\MagnetTags;

class DiscussionMagnetsController extends MagnetController
{
    private const MOST = 50;

    public function __construct(SettingsRepositoryInterface $settings, MagnetAccess $access, protected Cards $cards, protected TrackerScraper $scraper)
    {
        parent::__construct($settings, $access);
    }

    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $this->needs('tooltip_enabled', 'Tooltip feature is disabled');

        $id = (int) Arr::get($request->getQueryParams(), 'discussionId');

        if ($id < 1) {
            throw new MagnetProblem('invalid_discussion', 'Invalid discussion ID', 400);
        }

        $visible = Discussion::whereVisibleTo($actor)->whereKey($id)->exists();
        $cards = $visible ? $this->cards($id, $actor) : [];

        return [
            'discussion_id' => $id,
            'magnets' => array_map(fn (array $card): array => Arr::except($card, ['token', 'info_hash', 'details']), $cards),
            'list_seeders' => (object) $this->cards->listSeeders(array_column($cards, 'post_id'), $actor),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function cards(int $discussionId, User $actor): array
    {
        $wanted = $this->firstMagnets($discussionId, $actor);

        return $this->cards->of($wanted, $this->scraper->all(array_column($wanted, 0), ScrapeLimits::forTooltip($this->settings)), $actor);
    }

    /**
     * @return list<array{0: MagnetLink, 1: int}>
     */
    private function firstMagnets(int $discussionId, User $actor): array
    {
        $most = IntSetting::get($this->settings, 'tryhackx-magnet-link.tooltip_max_magnets', 3);
        $most = $most > 0 ? min($most, self::MOST) : self::MOST;
        $posts = [];

        Post::whereVisibleTo($actor)
            ->where('discussion_id', $discussionId)
            ->where('type', 'comment')
            ->where('content', 'like', '%<MAGNET%')
            ->orderBy('number')
            ->select(['id', 'content'])
            ->chunk(20, function ($found) use (&$posts, $most): bool {
                foreach ($found as $post) {
                    foreach (MagnetTags::tokens((string) $post->getRawOriginal('content')) as $token) {
                        $posts[$token] ??= (int) $post->id;
                    }
                }

                return count($posts) < $most;
            });

        $posts = array_slice($posts, 0, $most, true);
        $magnets = MagnetLink::query()->whereIn('token', array_keys($posts))->get()->keyBy('token');

        return array_values(array_map(
            fn (string $token): array => [$magnets->get($token), $posts[$token]],
            array_filter(array_keys($posts), fn (string $token): bool => $magnets->has($token))
        ));
    }
}
