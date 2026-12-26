<?php

namespace TryHackX\MagnetLink;

use Carbon\Carbon;
use Flarum\Post\Post;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use TryHackX\MagnetLink\Model\MagnetCustomName;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Support\MagnetTags;
use TryHackX\MagnetLink\Support\MyTracker;

class Cards
{
    public function __construct(
        private ConnectionInterface $db,
        private PostClicks $clicks,
        private LastState $state,
        private MyTracker $mine,
        private SettingsRepositoryInterface $settings,
    ) {
    }

    /**
     * @param list<array{0: MagnetLink, 1: int|null}> $wanted magnets, each with the post in which it is shown
     * @param array<int, array<string, mixed>|null> $states statistics by magnet id
     * @return list<array<string, mixed>>
     */
    public function of(array $wanted, array $states, User $actor): array
    {
        $posts = Post::whereVisibleTo($actor)->whereIn('id', array_filter(array_column($wanted, 1)))->pluck('id')->flip();
        $names = MagnetCustomName::query()->whereIn('post_id', $posts->keys())->get()->keyBy(fn (MagnetCustomName $name): string => $name->magnet_link_id.':'.$name->post_id);
        $cards = [];

        foreach ($wanted as [$magnet, $postId]) {
            $postId = $postId !== null && $posts->has($postId) ? $postId : null;
            $name = $names->get($magnet->id.':'.$postId)?->custom_name;

            $cards[] = [
                'success' => true,
                'token' => $magnet->token,
                'name' => $magnet->name,
                'info_hash' => $magnet->info_hash,
                'click_count' => $magnet->click_count,
                'scrape' => $states[$magnet->id] ?? null,
            ]
                + ($postId === null ? [] : ['post_id' => $postId, 'has_custom_name' => $name !== null])
                + ($name === null ? [] : ['custom_name' => $name])
                + ($this->mine->hidesDetails($magnet, $states[$magnet->id] ?? null) ? ['details' => false] : [])
                + ($magnet->getFileSize() === null ? [] : ['file_size' => $magnet->getFileSize(), 'file_size_formatted' => $magnet->getFormattedFileSize()]);
        }

        $this->remember($wanted, $posts);

        return $cards;
    }

    /**
     * @param list<int|null> $postIds
     * @return array<int, int> seeders for the list of discussions, by the id of the discussion
     */
    public function listSeeders(array $postIds, User $actor): array
    {
        if (! $this->settings->get('tryhackx-magnet-link.list_seeders')) {
            return [];
        }

        $topics = Post::whereVisibleTo($actor)->whereIn('id', array_filter($postIds))->distinct()->pluck('discussion_id');

        return $this->db->table('discussions')->whereIn('id', $topics)->whereNotNull('magnet_seeders')->pluck('magnet_seeders', 'id')->map(fn ($seeders): int => (int) $seeders)->all();
    }

    /**
     * @param list<array{0: MagnetLink, 1: int|null}> $wanted
     * @param Collection<int, int> $posts ids of the visible ones as keys
     */
    private function remember(array $wanted, Collection $posts): void
    {
        $hourAgo = Carbon::now()->subHour();
        $forgotten = array_filter(array_column($wanted, 0), fn (MagnetLink $magnet): bool => $magnet->last_viewed_at === null || $magnet->last_viewed_at->lt($hourAgo));

        if ($forgotten !== []) {
            $this->db->table('magnet_links')->whereIn('id', array_column($forgotten, 'id'))->update(['last_viewed_at' => Carbon::now()]);
        }

        $placed = $this->clicks->placed()->whereIn('post_id', $posts->keys())->get(['post_id', 'magnet_link_id'])->map(fn (object $row): string => $row->magnet_link_id.':'.$row->post_id)->flip();
        $new = array_filter($wanted, fn (array $pair): bool => $posts->has((string) $pair[1]) && ! $placed->has($pair[0]->id.':'.$pair[1]));

        foreach ($this->db->table('posts')->whereIn('id', array_column($new, 1))->get(['id', 'discussion_id', 'content']) as $post) {
            $this->clicks->place($post->id, MagnetLink::ofUris(MagnetTags::uris((string) $post->content))->pluck('id')->all());
            $this->state->countTopics([$post->discussion_id]);
        }
    }
}
