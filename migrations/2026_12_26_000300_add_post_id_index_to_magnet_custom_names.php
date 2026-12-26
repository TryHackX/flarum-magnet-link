<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('magnet_custom_names', fn (Blueprint $table) => $table->index('post_id'));
    },
    'down' => function (Builder $schema) {
        $schema->table('magnet_custom_names', fn (Blueprint $table) => $table->dropIndex(['post_id']));
    },
];
