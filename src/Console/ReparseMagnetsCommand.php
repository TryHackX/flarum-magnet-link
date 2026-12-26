<?php

namespace TryHackX\MagnetLink\Console;

use Flarum\Console\AbstractCommand;
use Flarum\Post\CommentPost;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\MagnetReparser;

class ReparseMagnetsCommand extends AbstractCommand
{
    public function __construct(private MagnetReparser $reparser)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('magnet:reparse')
            ->setDescription('Turn magnet links of old posts into cards')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only list the posts, change nothing');
    }

    protected function fire(): int
    {
        $dry = (bool) $this->input->getOption('dry-run');
        $count = $this->reparser->reparse($dry, fn (CommentPost $post) => $this->output->writeln("  post {$post->id}, topic {$post->discussion_id}: {$post->discussion?->title}"));

        $this->info($dry ? "Posts to change: {$count}. Nothing has been changed." : "Changed posts: {$count}.");

        return 0;
    }
}
