<?php

namespace TryHackX\MagnetLink\Console;

use Carbon\Carbon;
use Flarum\Console\AbstractCommand;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Support\Collection;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerScraper;

class RefreshStatsCommand extends AbstractCommand
{
    private const MOST = 20;
    private const SECONDS = 60;
    private const FRESH_MINUTES = 15;

    public function __construct(private SettingsRepositoryInterface $settings, private TrackerScraper $scraper, private LastState $last)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('magnet:refresh-stats')
            ->setDescription('Ask trackers about magnets that somebody looked at in the last week, 20 at a time (runs by itself every 5 minutes when it is on in the panel)')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Ask once about all magnets, for the first numbers on the list of discussions. It can take long');
    }

    protected function fire(): int
    {
        $asked = 0;

        if ($this->input->getOption('all')) {
            MagnetLink::query()->chunkById(self::MOST, function (Collection $magnets) use (&$asked): void {
                $asked += $this->refresh($magnets, INF);
                $this->info("Checked magnets: {$asked}.");
            });

            return 0;
        }

        $asked = $this->refresh(MagnetLink::query()
            ->where('last_viewed_at', '>', Carbon::now()->subWeek())
            ->where(fn ($query) => $query->whereNull('asked_at')->orWhere('asked_at', '<', Carbon::now()->subMinutes(self::FRESH_MINUTES)))
            ->orderByRaw('case when asked_at is null then 0 else 1 end')
            ->orderBy('asked_at')
            ->limit(self::MOST)
            ->get(), microtime(true) + self::SECONDS);

        $this->info("Checked magnets: {$asked}.");

        return 0;
    }

    /**
     * @param Collection<int, MagnetLink> $magnets
     * @return int how many of them were checked before the end of time or before the server got busy
     */
    private function refresh(Collection $magnets, float $end): int
    {
        $known = $this->scraper->known($magnets, ScrapeLimits::forTopic($this->settings), true);
        $asked = 0;

        foreach ($magnets as $magnet) {
            if (microtime(true) > $end) {
                break;
            }

            $state = $known[$magnet->id] ?? null;

            if ($state === null || ! empty($state['stale'])) {
                $state = $this->scraper->state($magnet, ScrapeLimits::forTopic($this->settings), true);
            }

            if (($state['error_type'] ?? null) === 'busy') {
                break;
            }

            if (isset($state['error_type'])) {
                $this->last->noteSilence($magnet);
            }

            $asked++;
        }

        return $asked;
    }
}
