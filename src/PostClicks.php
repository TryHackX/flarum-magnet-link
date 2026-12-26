<?php

namespace TryHackX\MagnetLink;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class PostClicks
{
    public const TABLE = 'magnet_post_clicks';

    public function __construct(private ConnectionInterface $db)
    {
    }

    public function add(int $postId, int $magnetId, int $clicks = 1, ?Carbon $at = null): void
    {
        $row = ['post_id' => $postId, 'magnet_link_id' => $magnetId];

        $this->rows()->insertOrIgnore($row);
        $this->rows()->where($row)->increment('clicks', $clicks);

        if ($at !== null) {
            $this->rows()->where($row)->where(fn (Builder $query) => $query->whereNull('last_clicked_at')->orWhere('last_clicked_at', '<', $at))->update(['last_clicked_at' => $at]);
        }
    }

    /**
     * @param array<int, int> $magnetIds all magnets that the post has now
     */
    public function place(int $postId, array $magnetIds): void
    {
        $this->rows()->where(['post_id' => $postId, 'in_post' => true])->whereNotIn('magnet_link_id', $magnetIds)->update(['in_post' => false]);

        if ($magnetIds !== []) {
            $this->rows()->upsert(
                array_map(fn (int $id): array => ['post_id' => $postId, 'magnet_link_id' => $id, 'in_post' => true], array_values(array_unique($magnetIds))),
                ['post_id', 'magnet_link_id'],
                ['in_post']
            );
        }
    }

    public function move(int $postId, int $from, int $to): int
    {
        $old = $this->rows()->where(['post_id' => $postId, 'magnet_link_id' => $from])->first();

        if ($old === null) {
            return 0;
        }

        $this->add($postId, $to, (int) $old->clicks, $old->last_clicked_at === null ? null : Carbon::parse($old->last_clicked_at));

        if ($old->in_post) {
            $this->rows()->where(['post_id' => $postId, 'magnet_link_id' => $to])->update(['in_post' => true]);
        }

        $this->rows()->where(['post_id' => $postId, 'magnet_link_id' => $from])->delete();

        return (int) $old->clicks;
    }

    /**
     * @param 'sum'|'max'|'last' $what
     * @return Builder rows of discussion_id and metric
     */
    public function ofTopics(string $what): Builder
    {
        $rows = $this->rows()->join('posts', 'posts.id', '=', self::TABLE.'.post_id')->where(self::TABLE.'.clicks', '>', 0)->groupBy('posts.discussion_id');
        $column = fn (string $name): string => $this->db->getQueryGrammar()->wrap(self::TABLE.'.'.$name);

        if ($what === 'max') {
            $perMagnet = $rows->groupBy(self::TABLE.'.magnet_link_id')->select('posts.discussion_id')->selectRaw('sum('.$column('clicks').') as clicks');

            return $this->db->query()->fromSub($perMagnet, 'magnets')->groupBy('discussion_id')->select('discussion_id')->selectRaw('max(clicks) as metric');
        }

        return $rows->select('posts.discussion_id')->selectRaw(($what === 'sum' ? 'sum('.$column('clicks') : 'max('.$column('last_clicked_at')).') as metric');
    }

    /**
     * @return Builder rows of magnets that are in a post, joined with the post
     */
    public function placed(): Builder
    {
        return $this->rows()->join('posts', 'posts.id', '=', self::TABLE.'.post_id')->where(self::TABLE.'.in_post', true);
    }

    private function rows(): Builder
    {
        return $this->db->table(self::TABLE);
    }
}
