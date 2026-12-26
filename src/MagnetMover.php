<?php

namespace TryHackX\MagnetLink;

use Illuminate\Database\ConnectionInterface;
use TryHackX\MagnetLink\Model\MagnetLink;

class MagnetMover
{
    public function __construct(private ConnectionInterface $db, private PostClicks $clicks)
    {
    }

    public function move(MagnetLink $from, MagnetLink $to, int $postId): void
    {
        $this->db->transaction(function () use ($from, $to, $postId): void {
            $here = $this->clicks->move($postId, $from->id, $to->id);
            $elsewhere = $this->db->table(PostClicks::TABLE)->where('magnet_link_id', $from->id)->where('clicks', '>', 0)->exists();

            $this->db->table('magnet_clicks')
                ->where('magnet_link_id', $from->id)
                ->where(fn ($query) => $query->where('post_id', $postId)->when(! $elsewhere, fn ($query) => $query->orWhereNull('post_id')))
                ->update(['magnet_link_id' => $to->id]);

            $this->count($from, $to, $elsewhere ? min($here, $from->click_count) : $from->click_count);
            $this->name($from, $to, $postId);
        });
    }

    public function merge(MagnetLink $from, MagnetLink $to): void
    {
        $this->db->transaction(function () use ($from, $to): void {
            foreach ($this->db->table(PostClicks::TABLE)->where('magnet_link_id', $from->id)->pluck('post_id') as $postId) {
                $this->clicks->move((int) $postId, $from->id, $to->id);
            }

            foreach ($this->db->table('magnet_custom_names')->where('magnet_link_id', $from->id)->pluck('post_id') as $postId) {
                $this->name($from, $to, (int) $postId);
            }

            $this->db->table('magnet_clicks')->where('magnet_link_id', $from->id)->update(['magnet_link_id' => $to->id]);
            $this->count($from, $to, $from->click_count);
            $from->delete();
        });
    }

    private function count(MagnetLink $from, MagnetLink $to, int $clicks): void
    {
        if ($clicks > 0) {
            $from->decrement('click_count', $clicks);
            $to->increment('click_count', $clicks);
        }
    }

    private function name(MagnetLink $from, MagnetLink $to, int $postId): void
    {
        $names = $this->db->table('magnet_custom_names')->where('post_id', $postId);

        if ((clone $names)->where('magnet_link_id', $to->id)->doesntExist()) {
            $names->where('magnet_link_id', $from->id)->update(['magnet_link_id' => $to->id]);
        }
    }
}
