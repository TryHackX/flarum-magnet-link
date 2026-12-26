<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Flarum\Post\Post;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\Api\MagnetProblem;
use TryHackX\MagnetLink\Model\MagnetCustomName;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\MagnetTags;

class RenameController extends MagnetController
{
    protected function answer(ServerRequestInterface $request, User $actor): array
    {
        $actor->assertRegistered();
        $this->needs('rename_enabled', 'Custom names are disabled');

        $magnet = $this->magnet(self::body($request, 'token'));
        $postId = self::postId(self::body($request, 'post_id')) ?? throw new MagnetProblem('post_id_required', 'Post ID is required', 400);
        $post = Post::whereVisibleTo($actor)->find($postId);

        if ($post === null || ! $actor->can('edit', $post)) {
            throw new MagnetProblem('not_author', 'You may not edit this post', 403);
        }

        if (! in_array($magnet->token, MagnetTags::tokens((string) $post->getRawOriginal('content')), true)) {
            throw new MagnetProblem('not_found', 'This post has no such magnet', 404);
        }

        if ($request->getMethod() === 'DELETE') {
            MagnetCustomName::query()->where(['magnet_link_id' => $magnet->id, 'post_id' => $postId])->delete();

            return [];
        }

        $typed = self::body($request, 'custom_name');
        $name = MagnetLink::cleanName(is_string($typed) ? $typed : '');

        if ($name === '' || mb_strlen($name) > 500) {
            throw new MagnetProblem('invalid_name', 'Name must be between 1 and 500 characters', 400);
        }

        MagnetCustomName::query()->upsert(
            [['magnet_link_id' => $magnet->id, 'post_id' => $postId, 'user_id' => $actor->id, 'custom_name' => $name]],
            ['magnet_link_id', 'post_id'],
            ['user_id', 'custom_name']
        );

        return ['custom_name' => $name];
    }
}
