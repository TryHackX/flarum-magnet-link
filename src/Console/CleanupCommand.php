<?php

namespace TryHackX\MagnetLink\Console;

use Flarum\Console\AbstractCommand;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\MagnetCleaner;

class CleanupCommand extends AbstractCommand
{
    public function __construct(private MagnetCleaner $cleaner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('magnet:cleanup')
            ->setDescription('Forget old addresses of clicks and tidy up after deleted posts and accounts (runs by itself every day)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count, change nothing')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Delete unused magnets also when it is switched off in the panel or when there are suspiciously many of them')
            ->addOption('min-age', null, InputOption::VALUE_REQUIRED, 'Leave unused magnets younger than this number of days', 7);
    }

    protected function fire(): int
    {
        $dry = (bool) $this->input->getOption('dry-run');
        $result = $this->cleaner->clean($dry, (bool) $this->input->getOption('force'), max(0, (int) $this->input->getOption('min-age')));

        $this->info($dry ? 'Nothing has been changed. A real run would find:' : 'Done:');
        $this->output->writeln([
            "  forgotten addresses of clicks: {$result['addresses']}",
            "  removed names of magnets from deleted posts: {$result['names']}",
            "  removed pauses in counting that are over: {$result['bans']}",
            "  magnets that nothing uses: {$result['unused']}, deleted: {$result['deleted']}",
        ]);

        if ($result['stopped'] !== null) {
            $this->error($result['stopped'] === 'unreadable'
                ? 'Unused magnets were left, because some posts with magnets cannot be read. Their numbers are in the log.'
                : 'Unused magnets were left, because there are suspiciously many of them. Look at the numbers first, --force deletes them.');

            return 1;
        }

        return 0;
    }
}
