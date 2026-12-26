<?php

namespace TryHackX\MagnetLink\Sort;

use Flarum\Api\Sort\SortColumn;
use Tobyz\JsonApiServer\Context;
use TryHackX\MagnetLink\PostClicks;

class MagnetClicksSort extends SortColumn
{
    /** @var 'sum'|'max'|'last' */
    private string $what = 'sum';

    /**
     * @param 'sum'|'max'|'last' $what
     */
    public static function of(string $name, string $what): static
    {
        $sort = static::make($name);
        $sort->what = $what;

        return $sort;
    }

    public function apply(object $query, string $direction, Context $context): void
    {
        $topics = resolve(PostClicks::class)->ofTopics($this->what);
        $metric = $query->getQuery()->getGrammar()->wrap('magnet_topics.metric');

        $query
            ->leftJoinSub($topics, 'magnet_topics', 'magnet_topics.discussion_id', '=', 'discussions.id')
            ->orderByRaw(($this->what === 'last' ? $metric : 'coalesce('.$metric.', 0)').' '.($direction === 'asc' ? 'asc' : 'desc'))
            ->orderByDesc('discussions.id');
    }
}
