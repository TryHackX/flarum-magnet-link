<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        if (! $schema->hasColumn('magnet_clicks', 'post_id')) {
            return;
        }

        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->index(['post_id', 'click_time'], 'magnet_clicks_post_id_click_time_index');
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->dropIndex('magnet_clicks_post_id_click_time_index');
        });
    },
];
