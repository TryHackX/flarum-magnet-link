<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable()->change();
        });

        foreach ($schema->getIndexes('magnet_clicks') as $index) {
            if ($index['columns'] === ['ip_address'] && ! $index['unique']) {
                $schema->table('magnet_clicks', fn (Blueprint $table) => $table->dropIndex($index['name']));
            }
        }
    },
    'down' => function (Builder $schema) {
        $schema->getConnection()->table('magnet_clicks')->whereNull('ip_address')->update(['ip_address' => '0.0.0.0']);

        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->string('ip_address', 45)->nullable(false)->change();
            $table->index('ip_address');
        });
    },
];
