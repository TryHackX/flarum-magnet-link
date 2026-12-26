<?php

use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $db = $schema->getConnection();

        $salt = $db->table('settings')
            ->where('key', 'tryhackx-magnet-link.token_salt')
            ->value('value');

        if (! $salt) {
            $salt = bin2hex(random_bytes(32));
            $db->table('settings')->updateOrInsert(
                ['key' => 'tryhackx-magnet-link.token_salt'],
                ['value' => $salt]
            );
        }

        $scheme = (int) ($db->table('settings')
            ->where('key', 'tryhackx-magnet-link.token_scheme')
            ->value('value') ?? 1);

        if ($scheme >= 2) {
            return;
        }

        $db->table('magnet_links')->orderBy('id')->chunkById(200, function ($rows) use ($db, $salt) {
            foreach ($rows as $row) {
                $newToken = hash('sha256', $row->magnet_uri . $salt);
                if ($newToken !== $row->token) {
                    $db->table('magnet_links')->where('id', $row->id)->update(['token' => $newToken]);
                }
            }
        });

        $db->table('settings')->updateOrInsert(
            ['key' => 'tryhackx-magnet-link.token_scheme'],
            ['value' => '2']
        );
    },
    'down' => function (Builder $schema) {
    },
];
