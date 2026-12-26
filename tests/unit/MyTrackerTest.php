<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\MyTracker;

class MyTrackerTest extends TestCase
{
    private const PAGE = 'https://Tracker.example.org/t/?hash={hash}';

    private function tracker(array $settings, string $blocks = ''): MyTracker
    {
        $values = new FakeSettings($settings);
        $values->set('tryhackx-homepage-blocks.whitelist_tracker_hosts', $blocks);

        return new MyTracker($values);
    }

    private function magnet(string $trackers): MagnetLink
    {
        return new MagnetLink(['magnet_uri' => 'magnet:?xt=urn:btih:'.str_repeat('a', 40).$trackers]);
    }

    #[Test]
    public function hosts_come_from_the_other_settings_until_somebody_writes_them(): void
    {
        $this->assertSame([], $this->tracker([])->hosts());
        $this->assertSame(['tracker.example.org'], $this->tracker(['info_url_pattern' => self::PAGE, 'own_tracker' => 'http://127.0.0.1:6969/scrape'])->hosts());
        $this->assertSame(
            ['own.example', 'a.example', '1.2.3.4', 'tracker.example.org'],
            $this->tracker(['info_url_pattern' => self::PAGE, 'own_tracker' => 'udp://own.example:1'], 'A.example, 1.2.3.4;udp://own.example:6969')->hosts()
        );
        $typed = $this->tracker(['info_url_pattern' => self::PAGE, 'my_tracker_hosts' => ' Mine.example, http://two.example:80/announce'], 'a.example');
        $this->assertSame([['mine.example', 'two.example'], ['a.example', 'tracker.example.org']], [$typed->hosts(), $typed->found()]);
    }

    public static function links(): array
    {
        return [
            'http' => ['&tr=http%3A%2F%2Fmine.example%3A6969%2Fannounce', null, false],
            'udp, small letters in the encoding and a different port' => ['&tr=udp%3a%2f%2fMINE.example%3a1', null, false],
            'numbered' => ['&tr.1=udp%3A%2F%2Fmine.example', null, false],
            'foreign' => ['&tr=udp%3A%2F%2Fother.example%3A1', null, true],
            'a host that only looks alike' => ['&tr=udp%3A%2F%2Fnotmine.example&tr=udp%3A%2F%2Fmine.example.evil.example&tr=udp%3A%2F%2Fx%2Fmine.example', null, true],
            'none' => ['', null, true],
            'none, but my tracker knows it' => ['', ['sources' => ['@own']], false],
            'none, counted by a foreign one' => ['', ['sources' => ['other.example']], true],
        ];
    }

    #[Test]
    #[DataProvider('links')]
    public function the_button_is_hidden_for_torrents_of_other_trackers(string $trackers, ?array $state, bool $hidden): void
    {
        $this->assertSame($hidden, $this->tracker(['info_only_mine' => '1', 'my_tracker_hosts' => 'mine.example'])->hidesDetails($this->magnet($trackers), $state));
        $this->assertFalse($this->tracker(['my_tracker_hosts' => 'mine.example'])->hidesDetails($this->magnet($trackers), $state));
    }
}
