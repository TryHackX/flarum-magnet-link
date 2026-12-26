<?php

namespace TryHackX\MagnetLink\Console;

use Carbon\Carbon;
use Flarum\Console\AbstractCommand;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\Model\MagnetClick;

class PruneMagnetClicksCommand extends AbstractCommand
{
    protected function configure(): void
    {
        $this
            ->setName('magnet:prune-clicks')
            ->setDescription('Delete the history of clicks older than --days; the counters and the sorting of topics stay')
            ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Number of days to keep')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count, change nothing');
    }

    protected function fire(): int
    {
        $days = (int) $this->input->getOption('days');

        if ($days < 1) {
            $this->error('Give a number of days to keep, for example --days=90.');

            return 1;
        }

        $before = Carbon::now()->subDays($days);

        $this->input->getOption('dry-run')
            ? $this->info('Clicks to delete: '.MagnetClick::query()->where('click_time', '<', $before)->count().'. Nothing has been changed.')
            : $this->info('Deleted clicks: '.MagnetClick::pruneOlderThan($before).'.');

        return 0;
    }
}
