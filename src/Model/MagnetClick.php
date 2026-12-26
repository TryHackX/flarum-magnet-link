<?php

namespace TryHackX\MagnetLink\Model;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $magnet_link_id
 * @property string|null $ip_address
 * @property int|null $user_id
 * @property int|null $post_id
 * @property \Carbon\Carbon $click_time
 */
class MagnetClick extends AbstractModel
{
    protected $table = 'magnet_clicks';

    protected $fillable = ['magnet_link_id', 'ip_address', 'user_id', 'post_id', 'click_time'];

    protected $casts = [
        'magnet_link_id' => 'integer',
        'user_id' => 'integer',
        'post_id' => 'integer',
        'click_time' => 'datetime',
    ];

    public $timestamps = false;

    public static function hasRecentClick(int $magnetLinkId, string $ip, int $days): bool
    {
        return static::where('magnet_link_id', $magnetLinkId)
            ->where('ip_address', $ip)
            ->where('click_time', '>=', Carbon::now()->subDays($days))
            ->exists();
    }

    public static function countRecentClicks(string $ip, int $minutes): int
    {
        return static::where('ip_address', $ip)
            ->where('click_time', '>=', Carbon::now()->subMinutes($minutes))
            ->count();
    }

    public static function pruneOlderThan(Carbon $cutoff, int $chunkSize = 5000): int
    {
        $total = 0;

        do {
            $ids = static::where('click_time', '<', $cutoff)->limit($chunkSize)->pluck('id');
            $total += $ids->isEmpty() ? 0 : static::whereIn('id', $ids)->delete();
        } while ($ids->count() === $chunkSize);

        return $total;
    }
}
