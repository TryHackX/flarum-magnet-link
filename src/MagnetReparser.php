<?php

namespace TryHackX\MagnetLink;

use Flarum\Formatter\Formatter;
use Flarum\Post\CommentPost;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Psr\Log\LoggerInterface;
use TryHackX\MagnetLink\Listener\SyncDiscussionMagnetFlag;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Support\MagnetTags;

class MagnetReparser
{
    public function __construct(
        private Formatter $formatter,
        private SettingsRepositoryInterface $settings,
        private PostClicks $clicks,
        private LastState $state,
        private LoggerInterface $logger,
    ) {
    }

    public function countPending(): int
    {
        $count = 0;

        $this->withLinks()->select(['id', 'content'])->toBase()->chunkById(500, function ($posts) use (&$count): void {
            $count += $posts->filter(fn (object $post): bool => $this->hasLooseLink((string) $post->content))->count();
        });

        return $count;
    }

    /**
     * @param (callable(CommentPost): void)|null $onPost
     * @return int posts that changed, or would change
     */
    public function reparse(bool $dry = false, ?callable $onPost = null): int
    {
        $count = 0;

        $this->withLinks()->chunkById(50, function ($posts) use (&$count, $dry, $onPost): void {
            foreach ($posts as $post) {
                try {
                    if ($this->read($post, $dry)) {
                        $count++;
                        $onPost && $onPost($post);
                    }
                } catch (\Throwable $e) {
                    $this->logger->warning('[magnet-link] post '.$post->id.' was not read again: '.$e->getMessage());
                }
            }
        });

        return $count;
    }

    private function read(CommentPost $post, bool $dry): bool
    {
        $before = (string) $post->getRawOriginal('content');

        if (! $this->hasLooseLink($before)) {
            return false;
        }

        $xml = $this->formatter->parse((string) $post->content, $post, $post->user);

        if (count(MagnetTags::uris($xml)) <= count(MagnetTags::uris($before))) {
            return false;
        }

        if (! $dry) {
            $post->setParsedContentAttribute($xml);
            $post->save();

            SyncDiscussionMagnetFlag::sync($post);

            $this->clicks->place($post->id, MagnetLink::ofUris(MagnetTags::uris($xml))->pluck('id')->all());
            $this->state->countTopics([$post->discussion_id]);
        }

        return true;
    }

    private function hasLooseLink(string $xml): bool
    {
        $rest = preg_replace('#<MAGNET>(?!\[magnet\]</MAGNET>).*?</MAGNET>#s', '', $xml) ?? $xml;

        return $this->settings->get('tryhackx-magnet-link.autolink_enabled')
            ? str_contains($rest, 'magnet:?')
            : preg_match('#\[magnet\b[^\]]*\](?:<[^>]*>|\s)*magnet:\?#i', $rest) === 1;
    }

    /**
     * @return Builder<CommentPost>
     */
    private function withLinks(): Builder
    {
        return CommentPost::query()->where('type', 'comment')->where('content', 'like', '%magnet:?%');
    }
}
