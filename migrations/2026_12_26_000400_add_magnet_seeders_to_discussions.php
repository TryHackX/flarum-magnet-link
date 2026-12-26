<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('discussions', function (Blueprint $table) {
            $table->unsignedInteger('magnet_seeders')->nullable()->index();
        });
    },
    'down' => function (Builder $schema) {
        $schema->table('discussions', fn (Blueprint $table) => $table->dropIndex(['magnet_seeders']));
        $schema->table('discussions', fn (Blueprint $table) => $table->dropColumn('magnet_seeders'));
    },
];
