<?php

namespace TryHackX\MagnetLink\Sort;

use Flarum\Api\Sort\SortColumn;
use TryHackX\MagnetLink\PostClicks;

class MagnetSorts
{
    public function __construct(private PostClicks $clicks)
    {
    }

    /**
     * @return SortColumn[]
     */
    public function __invoke(): array
    {
        return [
            MagnetClicksSort::of('magnetClicksTotal', 'sum', $this->clicks)->descendingAlias('most_magnet_clicks')->ascendingAlias('least_magnet_clicks'),
            MagnetClicksSort::of('magnetClicksMax', 'max', $this->clicks)->descendingAlias('most_magnet_clicks_single')->ascendingAlias('least_magnet_clicks_single'),
            MagnetClicksSort::of('magnetLastClicked', 'last', $this->clicks)->descendingAlias('recently_magnet_clicked')->ascendingAlias('oldest_magnet_clicked'),
            MagnetSeedersSort::make('magnetSeeders')->descendingAlias('most_magnet_seeders')->ascendingAlias('least_magnet_seeders'),
        ];
    }
}
