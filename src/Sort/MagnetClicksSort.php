<?php

namespace TryHackX\MagnetLink\Sort;

use Flarum\Api\Sort\SortColumn;
use Tobyz\JsonApiServer\Context;
use TryHackX\MagnetLink\PostClicks;

class MagnetClicksSort extends SortColumn
{
    /** @var 'sum'|'max'|'last' */
    private string $what;

    private PostClicks $clicks;

    /**
     * @param 'sum'|'max'|'last' $what
     */
    public static function of(string $name, string $what, PostClicks $clicks): static
    {
        $sort = static::make($name);
        $sort->what = $what;
        $sort->clicks = $clicks;

        return $sort;
    }

    public function apply(object $query, string $direction, Context $context): void
    {
        $topics = $this->clicks->ofTopics($this->what);
        $metric = $query->getQuery()->getGrammar()->wrap('magnet_topics.metric');

        $query
            ->leftJoinSub($topics, 'magnet_topics', 'magnet_topics.discussion_id', '=', 'discussions.id')
            ->orderByRaw(($this->what === 'last' ? $metric : 'coalesce('.$metric.', 0)').' '.($direction === 'asc' ? 'asc' : 'desc'))
            ->orderByDesc('discussions.id');
    }
}
