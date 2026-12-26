<?php

namespace TryHackX\MagnetLink\Tests\integration\console;

use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Console\PruneMagnetBansCommand;
use TryHackX\MagnetLink\Console\PruneMagnetClicksCommand;
use TryHackX\MagnetLink\Console\RefreshStatsCommand;
use TryHackX\MagnetLink\Console\ReparseMagnetsCommand;
use TryHackX\MagnetLink\Console\RetokenizeMagnetsCommand;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Tests\integration\FakeTrackers;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class CommandsTest extends MagnetTestCase
{
    #[Test]
    public function the_scheduler_waits_for_both_tasks(): void
    {
        $events = collect($this->app()->getContainer()->make(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains((string) $event->command, 'magnet:'))->values();

        $this->assertSame(['10 4 * * *', '*/5 * * * *'], $events->map(fn (Event $event): string => $event->expression)->all());
        $this->assertSame([false, false], $events->map(fn (Event $event): bool => $event->runInBackground)->all());
        $this->assertSame([true, true], $events->map(fn (Event $event): bool => $event->withoutOverlapping)->all());
    }

    #[Test]
    public function the_history_can_go_and_the_counters_stay(): void
    {
        $posted = $this->postMagnet();
        $this->insertClicks($posted['token'], $posted['post'], 2, '-91 days');
        $this->insertClicks($posted['token'], $posted['post'], 3, '-89 days');

        $this->assertSame(1, $this->console(PruneMagnetClicksCommand::class)[0]);
        $this->assertStringContainsString('Clicks to delete: 2', $this->console(PruneMagnetClicksCommand::class, ['--days' => 90, '--dry-run' => true])[1]);
        $this->assertSame(5, $this->database()->table('magnet_clicks')->count());

        $this->console(PruneMagnetClicksCommand::class, ['--days' => 90]);
        $this->assertSame([3, 5, 5], [$this->database()->table('magnet_clicks')->count(), (int) $this->database()->table('magnet_links')->value('click_count'), (int) $this->database()->table('magnet_post_clicks')->value('clicks')]);
    }

    #[Test]
    public function pauses_that_are_over_can_be_deleted_by_hand(): void
    {
        $this->app();
        $this->database()->table('magnet_bans')->insert([['ip_address' => 'a', 'ban_time' => Carbon::now()->subMinutes(30)], ['ip_address' => 'b', 'ban_time' => Carbon::now()->subMinutes(10)]]);

        $this->assertStringContainsString('Pauses to delete: 1.', $this->console(PruneMagnetBansCommand::class, ['--dry-run' => true])[1]);
        $this->assertSame(1, $this->console(PruneMagnetBansCommand::class, ['--minutes' => 0])[0]);
        $this->assertStringContainsString('Deleted pauses: 1.', $this->console(PruneMagnetBansCommand::class)[1]);
        $this->assertSame(['b'], $this->database()->table('magnet_bans')->pluck('ip_address')->all());
    }

    #[Test]
    public function reading_old_posts_again_names_the_topics_first(): void
    {
        $posted = $this->postText('x');
        $this->database()->table('posts')->where('id', $posted['post'])->update(['content' => '<t><p>[magnet]' . str_replace('&', '&amp;', self::MAGNET) . '[/magnet]</p></t>']);

        $dry = $this->console(ReparseMagnetsCommand::class, ['--dry-run' => true])[1];
        $this->assertStringContainsString('A magnet topic', $dry);
        $this->assertStringContainsString('Posts to change: 1. Nothing has been changed.', $dry);
        $this->assertSame(0, MagnetLink::query()->count());

        $this->assertStringContainsString('Changed posts: 1.', $this->console(ReparseMagnetsCommand::class)[1]);
        $this->assertSame(1, MagnetLink::query()->count());
    }

    #[Test]
    public function after_a_lost_salt_the_cards_work_again_and_copies_are_joined(): void
    {
        $posted = $this->postMagnet();
        $this->insertClicks($posted['token'], $posted['post'], 5);
        $this->api('POST', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post'], 'custom_name' => 'Name'], self::ADMIN);
        $this->assertStringContainsString('nothing to do', $this->console(RetokenizeMagnetsCommand::class)[1]);

        $this->changeSetting('token_salt', 'another');
        $this->send($this->request('GET', '/api/posts/' . $posted['post'], ['authenticatedAs' => self::MEMBER]));
        $copy = MagnetLink::query()->latest('id')->first();
        $this->assertSame(2, MagnetLink::query()->count());
        $this->insertClicks($copy->token, $posted['post'], 1);
        $this->info($copy->token, self::MEMBER, ['post_id' => (string) $posted['post']]);
        $this->assertSame([$copy->id], $this->database()->table('magnet_post_clicks')->where('in_post', true)->pluck('magnet_link_id')->map(fn ($id): int => (int) $id)->all());

        $this->assertStringContainsString('joined copies of the same link: 1', $this->console(RetokenizeMagnetsCommand::class)[1]);

        $magnet = MagnetLink::query()->sole();
        $this->assertSame([MagnetLink::generateToken(self::MAGNET), 6], [$magnet->token, $magnet->click_count]);
        $this->assertSame([6, 6], [$this->database()->table('magnet_clicks')->count(), (int) $this->database()->table('magnet_post_clicks')->sum('clicks')]);
        $this->assertSame([1], $this->database()->table('magnet_post_clicks')->pluck('in_post')->map(fn ($flag): int => (int) $flag)->all());
        $this->assertSame('Name', $this->body($this->info($magnet->token, self::MEMBER, ['post_id' => (string) $posted['post']]))['custom_name']);
    }

    #[Test]
    public function numbers_of_magnets_that_people_look_at_are_refreshed_in_the_background(): void
    {
        $magnets = array_map(fn (int $i): array => $this->postMagnet($this->uri("Film $i", str_repeat((string) $i, 40))), [1, 2, 3]);
        $table = fn () => $this->database()->table('magnet_links');
        $table()->where('name', 'Film 1')->update(['last_viewed_at' => Carbon::now()->subHour()]);
        $table()->where('name', 'Film 2')->update(['last_viewed_at' => Carbon::now()->subDays(8)]);
        $table()->where('name', 'Film 3')->update(['last_viewed_at' => Carbon::now()->subHour(), 'asked_at' => Carbon::now()->subMinutes(5)]);

        $this->assertStringContainsString('Checked magnets: 1.', $this->console(RefreshStatsCommand::class)[1]);

        $this->assertSame([4, null, null], $table()->orderBy('name')->pluck('seeders')->map(fn ($number): ?int => $number === null ? null : (int) $number)->all());
        $this->assertSame(4, (int) $this->database()->table('discussions')->where('id', $magnets[0]['discussion'])->value('magnet_seeders'));
        $this->assertStringContainsString('Checked magnets: 0.', $this->console(RefreshStatsCommand::class)[1]);

        $this->assertStringContainsString('Checked magnets: 3.', $this->console(RefreshStatsCommand::class, ['--all' => true])[1]);
        $this->assertSame([4, 4, 4], $table()->pluck('seeders')->map(fn ($number): int => (int) $number)->all());
    }

    #[Test]
    public function the_background_asks_also_about_numbers_that_the_cache_still_has(): void
    {
        $this->setting('tryhackx-magnet-link.cache_ttl', '3600');
        $posted = $this->postMagnet();
        $this->info($posted['token']);
        $this->database()->table('magnet_links')->update(['asked_at' => Carbon::now()->subMinutes(20)]);
        FakeTrackers::$answers = ['a.example' => [9, 10, 2]];

        $this->assertStringContainsString('Checked magnets: 1.', $this->console(RefreshStatsCommand::class)[1]);

        $this->assertSame(9, $this->body($this->info($posted['token']))['scrape']['seeders']);
        $this->assertStringContainsString('Checked magnets: 0.', $this->console(RefreshStatsCommand::class)[1]);
    }

    #[Test]
    public function silent_magnets_wait_for_their_turn_instead_of_blocking_the_others(): void
    {
        FakeTrackers::$answers = [];
        $this->postMagnet();
        $this->postMagnet('magnet:?xt=urn:btih:' . str_repeat('b', 40));
        $this->database()->table('magnet_links')->update(['last_viewed_at' => Carbon::now()]);

        $this->console(RefreshStatsCommand::class);

        $this->assertSame(2, $this->database()->table('magnet_links')->whereNotNull('asked_at')->whereNull('checked_at')->count());
        $this->assertStringContainsString('Checked magnets: 0.', $this->console(RefreshStatsCommand::class)[1]);
    }
}
