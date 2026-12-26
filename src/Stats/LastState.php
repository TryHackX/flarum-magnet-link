<?php

namespace TryHackX\MagnetLink\Stats;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\PostClicks;

class LastState
{
    private const DAYS = 30;
    private const COLUMNS = ['seeders', 'leechers', 'completed', 'checked_at', 'checked_by', 'asked_at'];

    public function __construct(private ConnectionInterface $db, private PostClicks $clicks)
    {
    }

    /**
     * @param array<int, MagnetLink> $magnets by id
     * @param array<int, array{seeders?: int, leechers?: int, completed?: int, sources?: list<string>}> $states by the same id
     */
    public function keep(array $magnets, array $states): void
    {
        $rows = $changed = [];

        foreach (array_intersect_key($states, $magnets) as $id => $state) {
            $magnet = $magnets[$id];

            if ($magnet->seeders !== ($state['seeders'] ?? 0)) {
                $changed[] = $id;
            }

            $magnet->forceFill([
                'seeders' => $state['seeders'] ?? 0,
                'leechers' => $state['leechers'] ?? 0,
                'completed' => $state['completed'] ?? $magnet->completed,
                'checked_at' => Carbon::now(),
                'checked_by' => mb_substr(implode(', ', $state['sources'] ?? []), 0, 255) ?: null,
                'asked_at' => Carbon::now(),
            ]);

            $rows[] = array_intersect_key($magnet->getAttributes(), array_flip(['id', 'token', 'info_hash', 'magnet_uri', ...self::COLUMNS]));
        }

        if ($rows !== []) {
            $this->db->table('magnet_links')->upsert($rows, ['id'], self::COLUMNS);
        }

        if ($changed !== []) {
            $this->countTopics($this->clicks->placed()->where('posts.number', 1)->whereIn('magnet_link_id', $changed)->distinct()->pluck('posts.discussion_id')->all());
        }
    }

    public function noteSilence(MagnetLink $magnet): void
    {
        $this->db->table('magnet_links')->where('id', $magnet->id)->update(['asked_at' => Carbon::now()]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function of(MagnetLink $magnet): ?array
    {
        if ($magnet->checked_at === null || $magnet->checked_at->lt(Carbon::now()->subDays(self::DAYS))) {
            return null;
        }

        return [
            'success' => true,
            'seeders' => (int) $magnet->seeders,
            'leechers' => (int) $magnet->leechers,
            'completed' => (int) $magnet->completed,
            'checked_at' => $magnet->checked_at->toIso8601String(),
            'sources' => $magnet->checked_by === null ? [] : explode(', ', $magnet->checked_by),
            'stale' => true,
        ];
    }

    /**
     * @param array<int, int> $discussionIds
     */
    public function countTopics(array $discussionIds): void
    {
        if ($discussionIds !== []) {
            $this->db->table('discussions')->whereIn('id', $discussionIds)->update(['magnet_seeders' => $this->clicks->placed()
                ->join('magnet_links', 'magnet_links.id', '=', PostClicks::TABLE.'.magnet_link_id')
                ->where('posts.number', 1)
                ->whereColumn('posts.discussion_id', 'discussions.id')
                ->selectRaw('max('.$this->db->getQueryGrammar()->wrap('magnet_links.seeders').')')]);
        }
    }
}
