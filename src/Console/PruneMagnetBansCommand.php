<?php

namespace TryHackX\MagnetLink\Console;

use Flarum\Console\AbstractCommand;
use Flarum\Settings\SettingsRepositoryInterface;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\Model\MagnetBan;
use TryHackX\MagnetLink\Support\IntSetting;

class PruneMagnetBansCommand extends AbstractCommand
{
    public function __construct(private SettingsRepositoryInterface $settings)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('magnet:prune-bans')
            ->setDescription('Delete pauses in counting clicks that are over (magnet:cleanup does it every day)')
            ->addOption('minutes', null, InputOption::VALUE_REQUIRED, 'Age in minutes, the time from the panel when not given')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only count, change nothing');
    }

    protected function fire(): int
    {
        $minutes = (int) ($this->input->getOption('minutes') ?? IntSetting::get($this->settings, 'tryhackx-magnet-link.ban_time', 20));

        if ($minutes < 1) {
            $this->error('Give a number of minutes, for example --minutes=20.');

            return 1;
        }

        $this->input->getOption('dry-run')
            ? $this->info('Pauses to delete: '.MagnetBan::expired($minutes)->count().'. Nothing has been changed.')
            : $this->info('Deleted pauses: '.MagnetBan::pruneExpired($minutes).'.');

        return 0;
    }
}
