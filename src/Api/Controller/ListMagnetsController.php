<?php

namespace TryHackX\MagnetLink\Api\Controller;

use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Psr\Http\Message\ServerRequestInterface;
use TryHackX\MagnetLink\PostClicks;

class ListMagnetsController extends AdminController
{
    private const PAGE = 20;
    private const SORTS = ['clicks' => 'click_count', 'seeders' => 'seeders', 'checked' => 'checked_at', 'created' => 'id', 'name' => 'name'];

    public function __construct(private ConnectionInterface $db, private PostClicks $clicks)
    {
    }

    protected function answer(ServerRequestInterface $request): array
    {
        $params = $request->getQueryParams();
        $page = max(1, (int) Arr::get($params, 'page'));
        $magnets = $this->db->table('magnet_links');

        $this->only($magnets, (string) Arr::get($params, 'view'), trim((string) Arr::get($params, 'q')));

        $total = $magnets->count();
        $rows = $this->sorted($magnets, (string) Arr::get($params, 'sort'))->forPage($page, self::PAGE)->get(['magnet_links.*']);

        return ['total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / self::PAGE)), 'magnets' => $this->described($rows)];
    }

    private function only(Builder $magnets, string $view, string $search): void
    {
        if ($view === 'dead') {
            $magnets->whereNotNull('asked_at')->where(fn (Builder $query) => $query->whereNull('checked_at')->orWhere('seeders', 0));
        } elseif ($view === 'unused') {
            $magnets->whereNotExists($this->clicks->placed()->whereColumn(PostClicks::TABLE.'.magnet_link_id', 'magnet_links.id'));
        }

        if ($search !== '') {
            $pattern = '%'.preg_replace('/[!%_]/', '!$0', $search).'%';
            $columns = array_map($this->db->getQueryGrammar()->wrap(...), ['magnet_links.name', 'magnet_links.info_hash']);
            $magnets->whereRaw("({$columns[0]} like ? escape '!' or {$columns[1]} like ? escape '!')", [$pattern, $pattern]);
        }
    }

    private function sorted(Builder $magnets, string $sort): Builder
    {
        $up = str_starts_with($sort, '+');
        $name = ltrim($sort, '+-');

        if ($name === 'month') {
            return $magnets
                ->leftJoinSub($this->clicksSince(30), 'recent', 'recent.magnet_link_id', '=', 'magnet_links.id')
                ->orderBy($this->db->raw('coalesce('.$this->db->getQueryGrammar()->wrap('recent.clicks').', 0)'), $up ? 'asc' : 'desc')
                ->orderByDesc('magnet_links.id');
        }

        return $magnets->orderBy('magnet_links.'.(self::SORTS[$name] ?? 'click_count'), $up ? 'asc' : 'desc')->orderByDesc('magnet_links.id');
    }

    /**
     * @param Collection<int, object> $rows
     * @return list<array<string, mixed>>
     */
    private function described(Collection $rows): array
    {
        $ids = $rows->pluck('id');
        $week = $this->clicksSince(7)->whereIn('magnet_link_id', $ids)->pluck('clicks', 'magnet_link_id');
        $month = $this->clicksSince(30)->whereIn('magnet_link_id', $ids)->pluck('clicks', 'magnet_link_id');
        $places = $this->clicks->placed()->join('discussions', 'discussions.id', '=', 'posts.discussion_id')->whereIn('magnet_link_id', $ids)->orderBy('posts.id')->get(['magnet_link_id', 'discussions.id', 'discussions.title', 'posts.number'])->groupBy('magnet_link_id');

        return $rows->map(fn (object $row): array => [
            'id' => (int) $row->id,
            'name' => $row->name,
            'info_hash' => $row->info_hash,
            'clicks' => (int) $row->click_count,
            'week' => (int) ($week[$row->id] ?? 0),
            'month' => (int) ($month[$row->id] ?? 0),
            'seeders' => $row->seeders === null ? null : (int) $row->seeders,
            'leechers' => $row->leechers === null ? null : (int) $row->leechers,
            'checked_at' => $row->checked_at === null ? null : Carbon::parse($row->checked_at)->toIso8601String(),
            'posts' => count($places[$row->id] ?? []),
            'topic' => isset($places[$row->id]) ? Arr::only((array) $places[$row->id]->first(), ['id', 'title', 'number']) : null,
        ])->values()->all();
    }

    private function clicksSince(int $days): Builder
    {
        return $this->db->table('magnet_clicks')->where('click_time', '>=', Carbon::now()->subDays($days))->groupBy('magnet_link_id')->select('magnet_link_id')->selectRaw('count(*) as clicks');
    }
}
