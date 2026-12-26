<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class PanelTest extends MagnetTestCase
{
    private function list(array $query = []): array
    {
        $response = $this->api('GET', '/list', [], self::ADMIN, $query);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->body($response);
    }

    #[Test]
    public function the_list_of_magnets_shows_clicks_seeders_and_places(): void
    {
        $magnets = array_map(fn (int $i): array => $this->postMagnet($this->uri("Film $i", str_repeat((string) $i, 40))), [1, 2, 3]);
        $this->insertClicks($magnets[0]['token'], $magnets[0]['post'], 4, '-20 days');
        $this->insertClicks($magnets[1]['token'], $magnets[1]['post'], 3, '-2 days');
        $this->database()->table('magnet_links')->where('name', 'Film 1')->update(['seeders' => 0, 'checked_at' => Carbon::now(), 'asked_at' => Carbon::now()]);
        $this->database()->table('magnet_links')->where('name', 'Film 2')->update(['seeders' => 7, 'checked_at' => Carbon::now(), 'asked_at' => Carbon::now()]);
        $this->database()->table('magnet_links')->insert(['token' => str_repeat('9', 64), 'info_hash' => str_repeat('9', 40), 'magnet_uri' => 'magnet:?x', 'name' => 'Left behind 100%']);

        $all = $this->list();
        $this->assertSame([4, 1, 1], [$all['total'], $all['page'], $all['pages']]);
        $this->assertSame(['Film 1', 'Film 2', 'Left behind 100%', 'Film 3'], array_column($all['magnets'], 'name'));
        $this->assertSame([[4, 0, 4, 0, 1], [3, 3, 3, 7, 1]], array_map(fn (array $magnet): array => [$magnet['clicks'], $magnet['week'], $magnet['month'], $magnet['seeders'], $magnet['posts']], array_slice($all['magnets'], 0, 2)));
        $this->assertSame(['id' => $magnets[0]['discussion'], 'title' => 'A magnet topic', 'number' => 1], $all['magnets'][0]['topic']);
        $this->assertStringNotContainsString('magnet:?', json_encode($all));

        $names = fn (array $query): array => array_column($this->list($query)['magnets'], 'name');
        $this->assertSame(['Film 2', 'Film 1'], array_slice($names(['sort' => '-seeders']), 0, 2));
        $this->assertSame('Film 1', $names(['sort' => '-month'])[0]);
        $this->assertSame(['Film 1', 'Film 2'], array_slice($names(['sort' => '+name']), 0, 2));
        $this->assertSame(['Film 1'], $names(['view' => 'dead']));
        $this->assertSame(['Left behind 100%'], $names(['view' => 'unused']));
        $this->assertSame(['Film 3'], $names(['q' => str_repeat('3', 20)]));
        $this->assertSame(['Left behind 100%'], $names(['q' => '100%']));
        $this->assertSame([], $names(['page' => '2']));
    }

    #[Test]
    public function a_magnet_that_left_its_post_is_unused_although_it_has_clicks(): void
    {
        $posted = $this->postMagnet($this->uri('Old'));
        $this->insertClicks($posted['token'], $posted['post'], 4);
        $this->editPost($posted['post'], '[magnet]' . $this->uri('New', str_repeat('c', 40)) . '[/magnet]');

        $this->assertSame(['Old'], array_column($this->list(['view' => 'unused'])['magnets'], 'name'));
    }

    #[Test]
    public function pauses_in_counting_can_be_lifted_and_show_no_addresses(): void
    {
        $this->app();
        $this->database()->table('magnet_bans')->insert([
            ['id' => 1, 'ip_address' => '83.12.44.7', 'ban_time' => Carbon::now()->subMinutes(5)],
            ['id' => 2, 'ip_address' => '83.12.44.8', 'ban_time' => Carbon::now()->subMinutes(50)],
        ]);

        $response = $this->api('GET', '/bans', [], self::ADMIN);
        $this->assertSame([1], array_column($this->body($response)['bans'], 'id'));
        $this->assertStringNotContainsString('83.12', (string) $response->getBody());

        $this->assertSame([], $this->body($this->api('DELETE', '/bans/1', [], self::ADMIN))['bans']);
        $this->assertSame([2], $this->database()->table('magnet_bans')->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    #[Test]
    public function checking_a_tracker_says_where_it_stopped(): void
    {
        $this->setting('tryhackx-magnet-link.scraper_host_allowlist', "127.0.0.1\nmissing.invalid");
        $check = fn (string $text): array => $this->body($this->api('POST', '/check', ['text' => $text], self::ADMIN));
        $again = fn () => $this->make('cache.store')->forget('tryhackx-magnet-link.check');
        $this->app();

        $rows = $check('magnet:?xt=urn:btih:' . self::HASH . '&tr=' . urlencode('udp://127.0.0.1:1') . '&tr=' . urlencode('wss://a.example') . '&tr=' . urlencode('http://other.example/announce') . '&tr=' . urlencode('http://missing.invalid'))['trackers'];
        $this->assertSame(['private', 'unsupported', 'not_on_list', 'unknown_host'], array_column($rows, 'problem'));

        $this->assertSame('too_soon', $check('udp://127.0.0.1:1')['error']);
        $again();
        $this->assertSame('empty', $check(' ')['error']);
    }

    #[Test]
    public function old_posts_are_counted_first_and_changed_later(): void
    {
        $posted = $this->postText('x');
        $this->database()->table('posts')->where('id', $posted['post'])->update(['content' => '<t><p>Old ' . str_replace('&', '&amp;', self::MAGNET) . '</p></t>']);

        $dry = $this->body($this->api('POST', '/reparse', ['dry_run' => true], self::ADMIN));
        $this->assertSame([1, [['id' => $posted['discussion'], 'title' => 'A magnet topic']]], [$dry['count'], $dry['topics']]);
        $this->assertSame(0, $this->database()->table('magnet_links')->count());

        $this->assertSame(1, $this->body($this->api('POST', '/reparse', [], self::ADMIN))['count']);
        $this->assertSame(1, $this->database()->table('magnet_links')->count());
        $this->assertSame(0, $this->body($this->api('POST', '/reparse', [], self::ADMIN))['count']);
    }
}
