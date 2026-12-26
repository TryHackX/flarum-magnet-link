<?php

use Illuminate\Database\Schema\Builder;
use TryHackX\MagnetLink\Model\MagnetLink;

return [
    'up' => function (Builder $schema) {
        $db = $schema->getConnection();

        $db->table('magnet_links')->select(['id', 'info_hash', 'magnet_uri', 'name'])->chunkById(500, function ($magnets) use ($db) {
            foreach ($magnets as $magnet) {
                $name = MagnetLink::nameFromUri($magnet->magnet_uri) ?? $magnet->info_hash;

                if ($name !== $magnet->name) {
                    $db->table('magnet_links')->where('id', $magnet->id)->update(['name' => $name]);
                }
            }
        });
    },
    'down' => function (Builder $schema) {
    },
];
