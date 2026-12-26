<?php

namespace TryHackX\MagnetLink\Model;

use Carbon\Carbon;
use Flarum\Database\AbstractModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * @property int $id
 * @property string $ip_address
 * @property \Carbon\Carbon $ban_time
 */
class MagnetBan extends AbstractModel
{
    protected $table = 'magnet_bans';

    protected $fillable = ['ip_address', 'ban_time'];

    protected $casts = [
        'ban_time' => 'datetime',
    ];

    public $timestamps = false;

    public static function isBanned(string $ip, int $minutes): bool
    {
        return static::where('ip_address', $ip)->where('ban_time', '>', Carbon::now()->subMinutes($minutes))->exists();
    }

    public static function banIp(string $ip): void
    {
        static::upsert([['ip_address' => $ip, 'ban_time' => Carbon::now()]], ['ip_address'], ['ban_time']);
    }

    public static function expired(int $minutes): Builder
    {
        return static::where('ban_time', '<=', Carbon::now()->subMinutes(max(0, $minutes)));
    }

    public static function pruneExpired(int $minutes): int
    {
        return static::expired($minutes)->delete();
    }
}
