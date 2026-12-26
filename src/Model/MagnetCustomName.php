<?php

namespace TryHackX\MagnetLink\Model;

use Flarum\Database\AbstractModel;

/**
 * @property int $id
 * @property int $magnet_link_id
 * @property int $post_id
 * @property int $user_id
 * @property string $custom_name
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class MagnetCustomName extends AbstractModel
{
    protected $table = 'magnet_custom_names';

    protected $fillable = ['magnet_link_id', 'post_id', 'user_id', 'custom_name'];

    protected $casts = [
        'magnet_link_id' => 'integer',
        'post_id' => 'integer',
        'user_id' => 'integer',
    ];

    public $timestamps = true;
}
