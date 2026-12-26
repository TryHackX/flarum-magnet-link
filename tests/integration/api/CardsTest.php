<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\FakeTrackers;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class CardsTest extends MagnetTestCase
{
    private function cards(string ...$items): array
    {
        $response = $this->api('GET', '/info', [], self::MEMBER, ['items' => implode(',', $items)]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->body($response)['cards'];
    }

    private function holdSlot(int $slot = 0)
    {
        $lock = $this->make('cache.store')->getStore()->lock('tryhackx-magnet-link.scrape-slot.' . $slot, 60);
        $this->assertTrue($lock->get());

        return $lock;
    }

    #[Test]
    public function many_cards_come_at_once_without_asking_trackers(): void
    {
        $magnets = array_map(fn (int $i): array => $this->postMagnet($this->uri("Film $i", str_repeat((string) $i, 40))), range(1, 9));
        $this->api('POST', '/rename', ['token' => $magnets[1]['token'], 'post_id' => $magnets[1]['post'], 'custom_name' => 'Own name'], self::ADMIN);
        $this->info($magnets[0]['token']);
        FakeTrackers::$asked = [];

        $cards = $this->cards(...array_map(fn (array $posted): string => $posted['token'] . '.' . $posted['post'], $magnets), ...['bad', str_repeat('a', 64) . '.1']);

        $this->assertSame(array_column($magnets, 'token'), array_column($cards, 'token'));
        $this->assertSame([4, null], [$cards[0]['scrape']['seeders'], $cards[2]['scrape']]);
        $this->assertSame(['Own name', 'Film 2'], [$cards[1]['custom_name'], $cards[1]['name']]);
        $this->assertSame([], FakeTrackers::$asked);
        $this->assertStringNotContainsString('magnet:?', json_encode($cards));
        $this->assertSame(9, $this->database()->table('magnet_links')->whereNotNull('last_viewed_at')->count());
    }

    #[Test]
    public function a_custom_name_is_only_for_those_who_see_the_post(): void
    {
        $posted = $this->postMagnet();
        $this->api('POST', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post'], 'custom_name' => 'Secret name'], self::ADMIN);
        $this->database()->table('posts')->where('id', $posted['post'])->update(['hidden_at' => '2020-01-01 00:00:00', 'hidden_user_id' => 1]);

        $this->assertStringNotContainsString('Secret', json_encode($this->cards($posted['token'] . '.' . $posted['post'])));
        $this->assertStringNotContainsString('Secret', (string) $this->info($posted['token'], self::MEMBER, ['post_id' => (string) $posted['post']])->getBody());
    }

    #[Test]
    public function busy_trackers_give_the_refresh_back(): void
    {
        $this->setting('tryhackx-magnet-link.scrape_max_concurrent', '1');
        $token = $this->postMagnet()['token'];
        $held = $this->holdSlot();

        $busy = $this->body($this->info($token));
        $this->assertSame(['busy', 'Some Movie 2020 1080p'], [$busy['scrape']['error_type'], $busy['name']]);

        $refresh = $this->body($this->info($token, self::MEMBER, ['refresh' => '1']));
        $this->assertSame('busy', $refresh['scrape']['error_type']);
        $this->assertArrayNotHasKey('refresh', $refresh);

        $held->release();
        $again = $this->body($this->info($token, self::MEMBER, ['refresh' => '1']));
        $this->assertSame([true, 4], [$again['scrape']['success'], $again['scrape']['seeders']]);

        $soon = $this->body($this->info($token, self::MEMBER, ['refresh' => '1']));
        $this->assertSame(['cooldown', 4], [$soon['refresh']['reason'], $soon['scrape']['seeders']]);
        $this->assertCount(1, FakeTrackers::$asked);
    }

    #[Test]
    public function a_cleared_number_of_the_cache_still_caches(): void
    {
        $this->setting('tryhackx-magnet-link.cache_ttl', '');
        $token = $this->postMagnet()['token'];

        $this->info($token);
        $this->info($token);

        $this->assertCount(1, FakeTrackers::$asked);
    }

    #[Test]
    public function silent_trackers_leave_the_last_known_numbers_with_their_time(): void
    {
        $this->setting('tryhackx-magnet-link.cache_enabled', '');
        $posted = $this->postMagnet();
        $this->assertArrayNotHasKey('stale', $this->body($this->info($posted['token']))['scrape']);
        $this->database()->table('magnet_links')->update(['checked_at' => Carbon::now()->subHours(3)]);
        FakeTrackers::$answers = [];

        foreach ([$this->body($this->info($posted['token'])), $this->cards($posted['token'] . '.' . $posted['post'])[0]] as $card) {
            $this->assertSame([true, true, 4, ['a.example']], [$card['scrape']['success'], $card['scrape']['stale'], $card['scrape']['seeders'], $card['scrape']['sources']]);
            $this->assertEqualsWithDelta(3 * 3600, Carbon::parse($card['scrape']['checked_at'])->diffInSeconds(Carbon::now()), 60);
        }

        $this->database()->table('magnet_links')->update(['checked_at' => Carbon::now()->subDays(40)]);
        $old = $this->body($this->info($posted['token']))['scrape'];
        $this->assertSame([false, 'no_response'], [$old['success'], $old['error_type']]);
    }

    #[Test]
    public function an_answer_that_nobody_shares_replaces_the_old_numbers(): void
    {
        $this->setting('tryhackx-magnet-link.cache_enabled', '');
        $posted = $this->postMagnet();
        $this->info($posted['token']);
        $this->assertSame(4, (int) $this->database()->table('discussions')->where('id', $posted['discussion'])->value('magnet_seeders'));

        FakeTrackers::$answers = ['a.example' => [0, 0, 0]];
        $scrape = $this->body($this->info($posted['token']))['scrape'];

        $this->assertSame([false, 'no_peers'], [$scrape['success'], $scrape['error_type']]);
        $magnet = $this->database()->table('magnet_links')->first();
        $this->assertSame([0, 0, 10], [(int) $magnet->seeders, (int) $magnet->leechers, (int) $magnet->completed]);
        $this->assertSame(0, (int) $this->database()->table('discussions')->where('id', $posted['discussion'])->value('magnet_seeders'));
    }

    #[Test]
    public function statistics_can_be_switched_off(): void
    {
        $this->setting('tryhackx-magnet-link.scraper_enabled', '');
        $posted = $this->postMagnet();

        $this->assertNull($this->body($this->info($posted['token']))['scrape']);
        $this->assertNull($this->cards($posted['token'] . '.')[0]['scrape']);
        $this->assertSame([], FakeTrackers::$asked);
    }

    #[Test]
    public function every_answer_carries_the_seeders_for_the_list_of_discussions(): void
    {
        $posted = $this->postMagnet();
        $id = (string) $posted['discussion'];
        $seeders = fn (string $path, array $query = []): string => json_encode(json_decode((string) $this->api('GET', $path, [], self::MEMBER, $query)->getBody())->list_seeders);
        $tooltip = fn (): string => $seeders('/discussion/'.$id);
        $card = fn (array $more = []): string => $seeders('/info/'.$posted['token'], $more + ['post_id' => (string) $posted['post']]);
        $cards = fn (): string => $seeders('/info', ['items' => $posted['token'].'.'.$posted['post']]);

        $this->assertSame(['{}', '{}', '{}'], [$tooltip(), $card(), $cards()]);

        $this->changeSetting('list_seeders', '1');
        FakeTrackers::$answers = ['a.example' => [9, 10, 2]];

        $this->assertSame('{"'.$id.'":4}', $cards());
        $this->assertSame('{"'.$id.'":9}', $card(['refresh' => '1']));
        $this->assertSame(['{"'.$id.'":9}', '{"'.$id.'":9}', '{}'], [$tooltip(), $cards(), $card(['post_id' => ''])]);

        $this->database()->table('posts')->where('id', $posted['post'])->update(['hidden_at' => '2020-01-01 00:00:00', 'hidden_user_id' => self::ADMIN]);
        $this->assertSame(['{}', '{}'], [$cards(), $card()]);
    }

    #[Test]
    public function the_details_button_can_be_only_for_torrents_of_my_tracker(): void
    {
        $posted = $this->postMagnet();
        $card = fn (): array => $this->body($this->api('GET', '/info', [], self::MEMBER, ['items' => $posted['token'].'.'.$posted['post']]))['cards'][0];

        $this->changeSetting('info_url_pattern', 'https://mine.example/{hash}');
        $this->assertArrayNotHasKey('details', $card());

        $this->changeSetting('info_only_mine', '1');
        $this->assertFalse($card()['details']);

        $this->changeSetting('my_tracker_hosts', 'other.example, A.example');
        $this->assertArrayNotHasKey('details', $card());
    }
}
