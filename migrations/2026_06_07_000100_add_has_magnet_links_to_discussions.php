<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        if (! $schema->hasColumn('discussions', 'has_magnet_links')) {
            $schema->table('discussions', function (Blueprint $table) {
                $table->boolean('has_magnet_links')->default(false);
                $table->index('has_magnet_links', 'discussions_has_magnet_links_index');
            });
        }

        $schema->getConnection()->table('discussions')
            ->whereIn('first_post_id', function ($query) {
                $query->select('id')
                    ->from('posts')
                    ->where('type', 'comment')
                    ->where('content', 'like', '%<MAGNET%');
            })
            ->update(['has_magnet_links' => true]);
    },
    'down' => function (Builder $schema) {
        if ($schema->hasColumn('discussions', 'has_magnet_links')) {
            $schema->table('discussions', function (Blueprint $table) {
                $table->dropIndex('discussions_has_magnet_links_index');
                $table->dropColumn('has_magnet_links');
            });
        }
    },
];
