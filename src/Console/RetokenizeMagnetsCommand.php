<?php

namespace TryHackX\MagnetLink\Console;

use Flarum\Console\AbstractCommand;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\TokenRetokenizer;

class RetokenizeMagnetsCommand extends AbstractCommand
{
    public function __construct(private TokenRetokenizer $retokenizer)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('magnet:retokenize')
            ->setDescription('Repair cards after the secret salt of the extension has been lost')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Count all tokens again also when they look right');
    }

    protected function fire(): int
    {
        if (! $this->input->getOption('force') && ! $this->retokenizer->isNeeded()) {
            $this->info('Tokens look right, nothing to do. --force counts them again.');

            return 0;
        }

        [$changed, $merged] = $this->retokenizer->retokenize();

        $this->info("Changed tokens: {$changed}, joined copies of the same link: {$merged}.");

        return 0;
    }
}
