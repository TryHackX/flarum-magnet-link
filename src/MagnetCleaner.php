<?php

namespace TryHackX\MagnetLink;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Psr\Log\LoggerInterface;
use TryHackX\MagnetLink\Model\MagnetBan;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Support\IntSetting;
use TryHackX\MagnetLink\Support\MagnetTags;

class MagnetCleaner
{
    public const STATE = 'tryhackx-magnet-link.cleanup_state';

    private const AT_ONCE = 500;
    private const SAFE_NUMBER = 20;
    private const SAFE_PART = 0.2;
    private const OWN_TABLES = ['posts', 'magnet_links', 'magnet_clicks', 'magnet_post_clicks', 'magnet_custom_names', 'magnet_bans'];

    /** @var list<int> */
    private array $unreadable = [];

    public function __construct(
        private ConnectionInterface $db,
        private SettingsRepositoryInterface $settings,
        private PostClicks $clicks,
        private MagnetMover $mover,
        private LastState $state,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param bool $dry only count
     * @param bool $force delete unused magnets also when there are suspiciously many of them, or when the switch in the panel is off
     * @return Result
     */
    public function clean(bool $dry = false, bool $force = false, int $minAgeDays = 7): array
    {
        $banMinutes = IntSetting::get($this->settings, 'tryhackx-magnet-link.ban_time', 20);
        $result = [
            'at' => Carbon::now()->toIso8601String(),
            'addresses' => $this->forgetAddresses($dry),
            'names' => $this->namesOfDeletedPosts($dry),
            'bans' => $dry ? MagnetBan::expired($banMinutes)->count() : MagnetBan::pruneExpired($banMinutes),
        ];

        $total = MagnetLink::query()->count();
        $unused = $this->unusedMagnets($dry, $minAgeDays);
        $wanted = $force || $this->settings->get('tryhackx-magnet-link.cleanup_unused');
        $stopped = match (true) {
            $this->unreadable !== [] => 'unreadable',
            count($unused) > self::SAFE_NUMBER && count($unused) > self::SAFE_PART * $total => 'too_many',
            default => null,
        };

        $result += ['unused' => count($unused), 'deleted' => 0, 'stopped' => $wanted && ! $force ? $stopped : null];

        if ($result['stopped'] !== null) {
            $this->logger->warning('[magnet-link] cleanup: unused magnets were not deleted ('.$stopped.'), '.count($unused).' of '.$total.', posts that cannot be read: '.implode(', ', array_slice($this->unreadable, 0, 20)));
        } elseif ($wanted && ! $dry) {
            $result['deleted'] = $this->delete($unused);
        }

        if (! $dry) {
            $this->db->table('discussions')->where('has_magnet_links', true)->orWhereNotNull('magnet_seeders')->select('id')->chunkById(self::AT_ONCE, function ($topics): void {
                $this->state->countTopics($topics->pluck('id')->all());
            });
            $this->settings->set(self::STATE, json_encode($result));
        }

        return $result;
    }

    private function forgetAddresses(bool $dry): int
    {
        $days = IntSetting::get($this->settings, 'tryhackx-magnet-link.click_ip_days', 30);
        $days = $days > 0 ? max($days, IntSetting::get($this->settings, 'tryhackx-magnet-link.self_interval', 1)) : 0;
        $known = fn (): Builder => $this->db->table('magnet_clicks')->where(fn (Builder $query) => $query->whereNotNull('ip_address')->orWhereNotNull('user_id'));
        $forget = ['ip_address' => null, 'user_id' => null];

        $ofDeletedAccounts = fn (): Builder => $known()->whereNotNull('user_id')->whereNotIn('user_id', $this->db->table('users')->select('id'));
        $old = fn (): Builder => $known()->where('click_time', '<', Carbon::now()->subDays($days));

        if ($dry) {
            return $ofDeletedAccounts()->count() + ($days > 0 ? $old()->whereIn('user_id', $this->db->table('users')->select('id'))->count() + $old()->whereNull('user_id')->count() : 0);
        }

        return $this->inParts('magnet_clicks', $ofDeletedAccounts, fn (Builder $rows): int => $rows->update($forget))
            + ($days > 0 ? $this->inParts('magnet_clicks', $old, fn (Builder $rows): int => $rows->update($forget)) : 0);
    }

    private function namesOfDeletedPosts(bool $dry): int
    {
        $names = fn (): Builder => $this->db->table('magnet_custom_names')->whereNotIn('post_id', $this->db->table('posts')->select('id'));

        if ($dry) {
            return $names()->count();
        }

        $this->db->table(PostClicks::TABLE)->whereNotIn('post_id', $this->db->table('posts')->select('id'))->delete();

        return $this->inParts('magnet_custom_names', $names, fn (Builder $rows): int => $rows->delete());
    }

    /**
     * @param \Closure(): Builder $rows
     * @param \Closure(Builder): int $do
     */
    private function inParts(string $table, \Closure $rows, \Closure $do): int
    {
        $total = $last = 0;

        do {
            $ids = $rows()->where('id', '>', $last)->orderBy('id')->limit(self::AT_ONCE)->pluck('id');
            $total += $ids->isEmpty() ? 0 : $do($this->db->table($table)->whereIn('id', $ids));
            $last = $ids->last();
        } while ($ids->count() === self::AT_ONCE);

        return $total;
    }

    /**
     * @return list<int>
     */
    private function unusedMagnets(bool $dry, int $minAgeDays): array
    {
        $used = $this->usedInPosts($dry);
        $unused = $hashes = [];

        MagnetLink::query()->where('created_at', '<=', Carbon::now()->subDays($minAgeDays))->select(['id', 'info_hash', 'magnet_uri'])->chunkById(self::AT_ONCE, function ($magnets) use (&$unused, &$hashes, $used): void {
            foreach ($magnets as $magnet) {
                if (! isset($used[sha1($magnet->magnet_uri)])) {
                    $unused[$magnet->id] = true;
                    $hashes[$magnet->info_hash][] = $magnet->id;
                }
            }
        });

        foreach ($unused === [] ? [] : $this->hashesOutsidePosts() as $hash => $_) {
            foreach ($hashes[$hash] ?? [] as $id) {
                unset($unused[$id]);
            }
        }

        return array_keys($unused);
    }

    /**
     * @return array<string, true> by sha1 of the link
     */
    private function usedInPosts(bool $dry): array
    {
        $used = [];
        $this->unreadable = [];

        $this->db->table('posts')->where('type', 'comment')->where('content', 'like', '%<MAGNET%')->select(['id', 'content'])->orderBy('id')->chunkById(200, function ($posts) use (&$used, $dry): void {
            foreach ($posts as $post) {
                if (MagnetTags::document((string) $post->content) === null) {
                    $this->unreadable[] = (int) $post->id;

                    continue;
                }

                $links = MagnetTags::uris((string) $post->content);

                foreach ($links as $link) {
                    $used[sha1($link)] = true;
                }

                if (! $dry) {
                    $this->clicks->place((int) $post->id, MagnetLink::query()->whereIn('token', array_map(MagnetLink::generateToken(...), $links))->pluck('id')->all());
                }
            }
        });

        return $used;
    }

    /**
     * @return array<string, true>
     */
    private function hashesOutsidePosts(): array
    {
        $schema = $this->db->getSchemaBuilder();
        $prefix = $this->db->getTablePrefix();
        $found = [];

        foreach ($schema->getTables($schema->getCurrentSchemaName()) as $table) {
            $name = str_starts_with($table['name'], $prefix) ? substr($table['name'], strlen($prefix)) : null;

            if ($name === null || in_array($name, self::OWN_TABLES, true)) {
                continue;
            }

            foreach ($schema->getColumns($name) as $column) {
                if (preg_match('/char|text|clob|json|blob/i', $column['type_name'].' '.$column['type']) !== 1) {
                    continue;
                }

                foreach ($this->db->table($name)->where(fn (Builder $query) => $query->where($column['name'], 'like', '%btih:%')->orWhere($column['name'], 'like', '%btmh:%'))->select($column['name'])->cursor() as $row) {
                    $found += array_fill_keys(MagnetTags::hashesIn((string) $row->{$column['name']}), true);
                }
            }
        }

        return $found;
    }

    /**
     * @param list<int> $unused
     */
    private function delete(array $unused): int
    {
        $deleted = 0;

        foreach (array_chunk($unused, self::AT_ONCE) as $ids) {
            foreach (MagnetLink::query()->whereIn('id', $ids)->get() as $magnet) {
                $this->giveClicksAway($magnet);
            }

            $deleted += $this->db->transaction(fn (): int => $this->db->table('magnet_links')->whereIn('id', $ids)->delete());
        }

        return $deleted;
    }

    private function giveClicksAway(MagnetLink $magnet): void
    {
        $posts = $this->db->table(PostClicks::TABLE)->where('magnet_link_id', $magnet->id)->pluck('post_id')
            ->merge($this->db->table('magnet_custom_names')->where('magnet_link_id', $magnet->id)->pluck('post_id'))
            ->unique();

        foreach ($posts as $postId) {
            $tokens = MagnetTags::tokens((string) $this->db->table('posts')->where('id', $postId)->value('content'));
            $new = MagnetLink::query()->whereIn('token', $tokens)->where('info_hash', $magnet->info_hash)->where('id', '!=', $magnet->id)->first();

            if ($new !== null) {
                $this->mover->move($magnet, $new, (int) $postId);
            }
        }
    }
}
