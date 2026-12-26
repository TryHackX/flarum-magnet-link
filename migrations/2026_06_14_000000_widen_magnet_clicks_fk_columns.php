<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
            $table->unsignedBigInteger('post_id')->nullable()->change();
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('magnet_clicks', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->nullable()->change();
            $table->unsignedInteger('post_id')->nullable()->change();
        });
    },
];
