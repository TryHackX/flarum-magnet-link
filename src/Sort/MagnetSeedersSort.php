<?php

namespace TryHackX\MagnetLink\Sort;

use Flarum\Api\Sort\SortColumn;
use Tobyz\JsonApiServer\Context;

class MagnetSeedersSort extends SortColumn
{
    public function apply(object $query, string $direction, Context $context): void
    {
        $column = $query->getQuery()->getGrammar()->wrap('discussions.magnet_seeders');

        $query
            ->orderByRaw('case when '.$column.' is null then 1 else 0 end')
            ->orderBy('discussions.magnet_seeders', $direction)
            ->orderByDesc('discussions.id');
    }
}
