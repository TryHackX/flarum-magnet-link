<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $db = $schema->getConnection();

        if (! $db->table('settings')->where('key', 'tryhackx-magnet-link.token_salt')->exists()) {
            $db->table('settings')->insert([
                'key' => 'tryhackx-magnet-link.token_salt',
                'value' => bin2hex(random_bytes(32)),
            ]);
        }

        $hasMagnets = $db->table('magnet_links')->exists();
        $hasScheme = $db->table('settings')->where('key', 'tryhackx-magnet-link.token_scheme')->exists();

        if (! $hasMagnets && ! $hasScheme) {
            $db->table('settings')->insert([
                'key' => 'tryhackx-magnet-link.token_scheme',
                'value' => '2',
            ]);
        }
    },
    'down' => function (Builder $schema) {
        $schema->getConnection()->table('settings')->whereIn('key', [
            'tryhackx-magnet-link.token_salt',
            'tryhackx-magnet-link.token_scheme',
        ])->delete();
    },
];
