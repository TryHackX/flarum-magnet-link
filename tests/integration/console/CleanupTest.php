<?php

namespace TryHackX\MagnetLink\Tests\integration\console;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Console\CleanupCommand;
use TryHackX\MagnetLink\MagnetCleaner;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class CleanupTest extends MagnetTestCase
{
    private function cleanup(array $options = []): array
    {
        [$code, $output] = $this->console(CleanupCommand::class, $options);

        return [$code, json_decode((string) $this->database()->table('settings')->where('key', MagnetCleaner::STATE)->value('value'), true) ?? [], $output];
    }

    private function age(string $when = '-30 days'): void
    {
        $this->database()->table('magnet_links')->update(['created_at' => Carbon::parse($when)]);
    }

    private function names(): array
    {
        return $this->database()->table('magnet_links')->orderBy('id')->pluck('name')->all();
    }

    #[Test]
    public function addresses_of_old_clicks_are_forgotten_and_counters_stay(): void
    {
        $posted = $this->postMagnet();
        $this->insertClicks($posted['token'], $posted['post'], 2, '-31 days', self::MEMBER);
        $this->insertClicks($posted['token'], $posted['post'], 3, '-29 days', self::MEMBER);
        $known = fn (): array => [$this->database()->table('magnet_clicks')->whereNotNull('ip_address')->count(), $this->database()->table('magnet_clicks')->whereNotNull('user_id')->count()];

        [, $state, $output] = $this->cleanup(['--dry-run' => true]);
        $this->assertSame([[5, 5], []], [$known(), $state]);
        $this->assertStringContainsString('forgotten addresses of clicks: 2', $output);

        [$code, $state] = $this->cleanup();
        $this->assertSame([0, 2, [3, 3]], [$code, $state['addresses'], $known()]);
        $this->assertSame([5, 5], [$this->database()->table('magnet_clicks')->count(), (int) $this->database()->table('magnet_links')->value('click_count')]);

        $this->database()->table('users')->where('id', self::MEMBER)->delete();
        $this->cleanup();
        $this->assertSame([0, 0], $known());
    }

    #[Test]
    public function the_time_for_addresses_can_be_switched_off_and_is_never_shorter_than_counting_needs(): void
    {
        $this->setting('tryhackx-magnet-link.click_ip_days', '0');
        $posted = $this->postMagnet();
        $this->insertClicks($posted['token'], $posted['post'], 2, '-300 days');
        $this->insertClicks($posted['token'], $posted['post'], 2, '-8 days');
        $known = fn (): int => $this->database()->table('magnet_clicks')->whereNotNull('ip_address')->count();

        $this->cleanup();
        $this->assertSame(4, $known());

        $this->changeSetting('click_ip_days', '1');
        $this->changeSetting('self_interval', '10');
        $this->cleanup();
        $this->assertSame(2, $known());
    }

    #[Test]
    public function names_and_rows_of_deleted_posts_and_old_pauses_go_away(): void
    {
        $posted = $this->postMagnet();
        $gone = $this->postMagnet($this->uri('Other', str_repeat('b', 40)));

        foreach ([$posted, $gone] as $one) {
            $this->api('POST', '/rename', ['token' => $one['token'], 'post_id' => $one['post'], 'custom_name' => 'Name'], self::ADMIN);
        }

        $this->database()->table('discussions')->where('id', $gone['discussion'])->delete();
        $this->database()->table('posts')->where('id', $gone['post'])->delete();
        $this->database()->table('magnet_bans')->insert([['ip_address' => 'a', 'ban_time' => Carbon::now()->subHours(2)], ['ip_address' => 'b', 'ban_time' => Carbon::now()->subMinute()]]);

        [, $state] = $this->cleanup();

        $this->assertSame([1, 1], [$state['names'], $state['bans']]);
        $this->assertSame([$posted['post']], $this->database()->table('magnet_custom_names')->pluck('post_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame([$posted['post']], $this->database()->table('magnet_post_clicks')->pluck('post_id')->map(fn ($id): int => (int) $id)->all());
        $this->assertSame(['b'], $this->database()->table('magnet_bans')->pluck('ip_address')->all());
    }

    #[Test]
    public function magnets_that_nothing_uses_are_deleted_only_when_it_is_on_and_after_a_week(): void
    {
        $posted = $this->postMagnet($this->uri('Old'));
        $this->editPost($posted['post'], '[magnet]' . $this->uri('New', str_repeat('c', 40)) . '[/magnet]');
        $this->age();

        [, $state] = $this->cleanup();
        $this->assertSame([1, 0, ['Old', 'New']], [$state['unused'], $state['deleted'], $this->names()]);

        $this->changeSetting('cleanup_unused', '1');
        $this->age('-6 days');
        $this->cleanup();
        $this->assertSame(['Old', 'New'], $this->names());

        [, $state] = $this->cleanup(['--min-age' => 0]);
        $this->assertSame([1, ['New']], [$state['deleted'], $this->names()]);
    }

    #[Test]
    public function a_hash_that_is_anywhere_else_in_the_database_saves_the_magnet(): void
    {
        $this->setting('tryhackx-magnet-link.cleanup_unused', '1');
        $gone = $this->postMagnet($this->uri('Page', '6162636465666768696a6b6c6d6e6f7071727374'));
        $this->editPost($gone['post'], '[magnet]' . $this->uri('New', str_repeat('c', 40)) . '[/magnet]');
        $this->age();
        $this->setting('some_page', 'x');
        $this->database()->table('settings')->insert(['key' => 'some_text_of_a_page', 'value' => '<a href="magnet:?xt=urn:btih:mfrggzdfmztwq2lknnwg23tpobyxe43u&amp;dn=x">']);

        [, $state] = $this->cleanup();
        $this->assertSame([0, ['Page', 'New']], [$state['unused'], $this->names()]);

        $this->database()->table('settings')->where('key', 'some_text_of_a_page')->delete();
        $this->cleanup();
        $this->assertSame(['New'], $this->names());
    }

    #[Test]
    public function clicks_left_on_the_old_link_of_the_same_torrent_are_saved_first(): void
    {
        $this->setting('tryhackx-magnet-link.cleanup_unused', '1');
        $posted = $this->postMagnet($this->uri('Film', tracker: 'b.example'));
        $this->database()->table('magnet_links')->insert(['id' => 90, 'token' => str_repeat('9', 64), 'info_hash' => strtoupper(self::HASH), 'magnet_uri' => $this->uri('Film', tracker: 'old.example'), 'name' => 'Film old', 'click_count' => 0]);
        $this->database()->table('magnet_custom_names')->insert(['magnet_link_id' => 90, 'post_id' => $posted['post'], 'user_id' => self::AUTHOR, 'custom_name' => 'My name']);
        $this->insertClicks(str_repeat('9', 64), $posted['post'], 5);
        $this->age();

        $this->cleanup();

        $this->assertSame([['Film'], 5], [$this->names(), (int) $this->database()->table('magnet_links')->value('click_count')]);
        $this->assertSame(5, $this->database()->table('magnet_clicks')->count());
        $this->assertSame('My name', $this->database()->table('magnet_custom_names')->value('custom_name'));
    }

    #[Test]
    public function something_strange_stops_the_deleting(): void
    {
        $this->setting('tryhackx-magnet-link.cleanup_unused', '1');
        $posted = $this->postMagnet();
        $rows = array_map(fn (int $i): array => ['token' => str_pad((string) $i, 64, '0', STR_PAD_LEFT), 'info_hash' => str_pad((string) $i, 40, '0', STR_PAD_LEFT), 'magnet_uri' => "magnet:?$i", 'name' => "Unused $i"], range(1, 21));
        $this->database()->table('magnet_links')->insert($rows);
        $this->age();

        [$code, $state, $output] = $this->cleanup();
        $this->assertSame([1, 'too_many', 21, 0, 22], [$code, $state['stopped'], $state['unused'], $state['deleted'], count($this->names())]);
        $this->assertStringContainsString('suspiciously many', $output);

        $this->database()->table('magnet_links')->where('name', 'like', 'Unused 1%')->delete();
        $this->database()->table('posts')->where('id', $posted['post'])->update(['content' => '<r><MAGNET>broken</r>']);
        [$code, $state] = $this->cleanup();
        $this->assertSame([1, 'unreadable'], [$code, $state['stopped']]);

        [$code, $state] = $this->cleanup(['--force' => true]);
        $this->assertSame([0, null, 0], [$code, $state['stopped'], count($this->names())]);
    }
}
