<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class ClickTest extends MagnetTestCase
{
    #[Test]
    public function a_click_returns_the_link_and_counts_each_address_once(): void
    {
        $posted = $this->postMagnet();

        $first = $this->click($posted);
        $this->assertTrue($first['success']);
        $this->assertSame([self::MAGNET, 1, true], [$first['magnet_uri'], $first['click_count'], $first['click_recorded']]);

        $again = $this->click($posted, self::AUTHOR);
        $this->assertSame([self::MAGNET, 1, false], [$again['magnet_uri'], $again['click_count'], $again['click_recorded']]);

        $this->assertSame(1, $this->database()->table('magnet_clicks')->count());
        $this->assertSame(self::MEMBER, (int) $this->database()->table('magnet_clicks')->value('user_id'));

        $row = $this->database()->table('magnet_post_clicks')->where('post_id', $posted['post'])->first();
        $this->assertSame(1, (int) $row->clicks);
        $this->assertNotNull($row->last_clicked_at);
    }

    #[Test]
    public function another_click_at_the_same_moment_is_not_counted(): void
    {
        $posted = $this->postMagnet();
        $id = MagnetLink::findByToken($posted['token'])->id;
        $key = 'tryhackx-magnet-link.click.' . sha1($id . '|127.0.0.1');

        $this->make('cache.store')->add($key, 1, 5);
        $busy = $this->click($posted);
        $this->assertSame([self::MAGNET, false, 0], [$busy['magnet_uri'], $busy['click_recorded'], $busy['click_count']]);

        $this->make('cache.store')->forget($key);
        $this->assertTrue($this->click($posted)['click_recorded']);
        $this->assertNull($this->make('cache.store')->get($key));
    }

    #[Test]
    public function a_click_belongs_to_a_post_only_when_the_post_has_the_magnet(): void
    {
        $posted = $this->postMagnet();
        $other = $this->postText('No magnet here', self::MEMBER);

        $this->assertTrue($this->click(['token' => $posted['token'], 'post' => $other['post']])['click_recorded']);
        $this->assertNull($this->database()->table('magnet_clicks')->value('post_id'));
        $this->assertSame(0, (int) $this->database()->table('magnet_post_clicks')->sum('clicks'));
    }

    #[Test]
    public function cleared_number_settings_fall_back_to_their_defaults(): void
    {
        foreach (['ban_interval_count', 'ban_interval', 'ban_time', 'self_interval'] as $key) {
            $this->setting('tryhackx-magnet-link.' . $key, '');
        }
        $posted = $this->postMagnet();

        $click = $this->click($posted);
        $this->assertSame([true, 1], [$click['click_recorded'], $click['click_count']]);
        $this->assertSame(0, $this->database()->table('magnet_bans')->count());
        $this->assertFalse($this->click($posted)['click_recorded']);
    }

    #[Test]
    public function too_many_clicks_stop_the_counter_but_not_the_links(): void
    {
        $this->setting('tryhackx-magnet-link.ban_interval_count', '2');
        $magnets = array_map(fn (int $i): array => $this->postMagnet($this->uri("Film $i", str_repeat((string) $i, 40))), [1, 2, 3, 4]);

        $counted = array_map(fn (array $posted): bool => $this->click($posted)['click_recorded'], $magnets);

        $this->assertSame([true, true, false, false], $counted);
        $this->assertSame(1, $this->database()->table('magnet_bans')->count());
        $this->assertSame($this->uri('Film 4', str_repeat('4', 40)), $this->click($magnets[3])['magnet_uri']);
    }

    #[Test]
    public function all_magnets_of_a_post_at_once(): void
    {
        $links = array_map(fn (int $i): string => $this->uri("Episode $i", str_repeat((string) $i, 40)), [3, 1, 2]);
        $posted = $this->postText(implode("\n\n", array_map(fn (string $link): string => "[magnet]{$link}[/magnet]", $links)));

        $all = $this->body($this->api('POST', '/click-many', ['post_id' => $posted['post']]));
        $this->assertSame($links, array_column($all['magnets'], 'magnet_uri'));
        $this->assertSame([1, 1, 1], array_column($all['magnets'], 'click_count'));

        $this->assertSame(404, $this->api('POST', '/click-many', ['post_id' => 9999])->getStatusCode());
        $this->assertSame(403, $this->api('POST', '/click-many', ['post_id' => $posted['post']], null)->getStatusCode());
        $this->changeSetting('copy_all_enabled', '');
        $this->assertSame('feature_disabled', $this->body($this->api('POST', '/click-many', ['post_id' => $posted['post']]))['error']);
    }
}
