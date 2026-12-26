<?php

namespace TryHackX\MagnetLink\Listener;

use Flarum\Formatter\Formatter;
use Flarum\Post\CommentPost;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use Psr\Log\LoggerInterface;
use TryHackX\MagnetLink\MagnetMover;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\PostClicks;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Support\MagnetTags;

class EnsureMagnetRecords
{
    public function __construct(
        private Formatter $formatter,
        private PostClicks $clicks,
        private MagnetMover $mover,
        private LastState $state,
        private LoggerInterface $logger,
    ) {
    }

    public function handle(Posted|Revised $event): void
    {
        $post = $event->post;

        $links = MagnetTags::uris((string) $post->getRawOriginal('content'));
        $had = $event instanceof Revised && stripos($event->oldContent, 'magnet:?') !== false;

        if ($links === [] && ! $had) {
            return;
        }

        try {
            $magnets = MagnetLink::ofUris($links)->values()->all();

            if ($had) {
                $this->follow($event, $post, $links, $magnets);
            }

            $this->clicks->place($post->id, array_column($magnets, 'id'));

            if ((int) $post->number === 1) {
                $this->state->countTopics([$post->discussion_id]);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('[magnet-link] magnets of post '.$post->id.': '.$e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * @param list<string> $links
     * @param list<MagnetLink> $magnets
     */
    private function follow(Revised $event, CommentPost $post, array $links, array $magnets): void
    {
        $old = array_diff(MagnetTags::uris($this->formatter->parse($event->oldContent, $post, $post->user)), $links);

        foreach (MagnetLink::query()->whereIn('token', array_map(MagnetLink::generateToken(...), $old))->get() as $gone) {
            foreach ($magnets as $magnet) {
                if ($magnet->info_hash === $gone->info_hash && $magnet->id !== $gone->id) {
                    $this->mover->move($gone, $magnet, $post->id);

                    break;
                }
            }
        }
    }
}
