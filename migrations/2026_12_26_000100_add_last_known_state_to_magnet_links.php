<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->table('magnet_links', function (Blueprint $table) {
            $table->string('info_hash', 64)->change();
            $table->unsignedInteger('seeders')->nullable();
            $table->unsignedInteger('leechers')->nullable();
            $table->unsignedInteger('completed')->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->string('checked_by', 255)->nullable();
            $table->dateTime('asked_at')->nullable();
            $table->dateTime('last_viewed_at')->nullable()->index();
        });
    },
    'down' => function (Builder $schema) {
        $schema->getConnection()->table('magnet_links')->whereRaw('length(info_hash) > 40')->delete();

        $schema->table('magnet_links', function (Blueprint $table) {
            $table->dropIndex(['last_viewed_at']);
        });

        $schema->table('magnet_links', function (Blueprint $table) {
            $table->dropColumn(['seeders', 'leechers', 'completed', 'checked_at', 'checked_by', 'asked_at', 'last_viewed_at']);
            $table->string('info_hash', 40)->change();
        });
    },
];
