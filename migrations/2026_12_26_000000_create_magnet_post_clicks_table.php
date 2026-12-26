<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use TryHackX\MagnetLink\Support\MagnetTags;

return [
    'up' => function (Builder $schema) {
        $schema->create('magnet_post_clicks', function (Blueprint $table) {
            $table->unsignedBigInteger('post_id');
            $table->unsignedInteger('magnet_link_id');
            $table->unsignedInteger('clicks')->default(0);
            $table->dateTime('last_clicked_at')->nullable();
            $table->boolean('in_post')->default(false);

            $table->primary(['post_id', 'magnet_link_id']);
            $table->foreign('magnet_link_id')->references('id')->on('magnet_links')->onDelete('cascade');
        });

        $db = $schema->getConnection();

        $db->table('magnet_post_clicks')->insertUsing(
            ['post_id', 'magnet_link_id', 'clicks', 'last_clicked_at'],
            $db->table('magnet_clicks')
                ->whereNotNull('post_id')
                ->groupBy('post_id', 'magnet_link_id')
                ->select('post_id', 'magnet_link_id')
                ->selectRaw('count(*)')
                ->selectRaw('max(click_time)')
        );

        $magnets = [];

        foreach ($db->table('magnet_links')->select(['id', 'magnet_uri'])->cursor() as $magnet) {
            $magnets[sha1($magnet->magnet_uri)] = $magnet->id;
        }

        $db->table('posts')->where('content', 'like', '%<MAGNET%')->select(['id', 'content'])->chunkById(200, function ($posts) use ($db, $magnets) {
            $rows = [];

            foreach ($posts as $post) {
                foreach (MagnetTags::uris((string) $post->content) as $uri) {
                    if (isset($magnets[sha1($uri)])) {
                        $rows[] = ['post_id' => $post->id, 'magnet_link_id' => $magnets[sha1($uri)], 'in_post' => true];
                    }
                }
            }

            if ($rows !== []) {
                $db->table('magnet_post_clicks')->upsert($rows, ['post_id', 'magnet_link_id'], ['in_post']);
            }
        });
    },
    'down' => function (Builder $schema) {
        $schema->dropIfExists('magnet_post_clicks');
    },
];
