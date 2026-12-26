<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\TrackerList;

class TrackerListTest extends TestCase
{
    private function trackers(string $query, array $settings = []): array
    {
        return (new TrackerList(new FakeSettings($settings)))->of(new MagnetLink(['magnet_uri' => 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567'.$query]));
    }

    #[Test]
    public function every_tracker_once_whatever_the_letters_and_the_port(): void
    {
        $this->assertSame(
            ['udp://a.example:6969', 'http://b.example:80/announce?k=1', 'http://b.example:80/other'],
            $this->trackers('&tr=UDP%3A%2F%2FA.example%3A6969%2Fannounce&tr.1=udp%3A%2F%2Fa.example%3A6969&tr=http%3A%2F%2Fb.example%2Fannounce%3Fk%3D1&tr=http%3A%2F%2FB.example%3A80%2Fannounce&tr=http%3A%2F%2Fb.example%2Fother&tr=wss%3A%2F%2Fc.example')
        );
    }

    #[Test]
    public function only_trackers_that_may_be_asked(): void
    {
        $this->assertSame([], $this->trackers('&dn=x'));
        $this->assertSame([], $this->trackers('&tr=wss%3A%2F%2Fa.example'));
        $this->assertSame([], $this->trackers('&tr=udp%3A%2F%2Fa.example', ['http_only' => '1']));
        $this->assertSame([], $this->trackers('&tr=udp%3A%2F%2Fa.example', ['scraper_host_allowlist' => "b.example\nhttp://c.example/announce"]));
    }

    #[Test]
    public function the_preferred_ones_go_first_and_the_rest_keeps_its_order(): void
    {
        $query = '&tr=udp%3A%2F%2Fa.example&tr=udp%3A%2F%2Fb.example&tr=udp%3A%2F%2Fc.example&tr=udp%3A%2F%2Fd.example';

        $this->assertSame(
            ['udp://d.example:80', 'udp://b.example:80', 'udp://a.example:80', 'udp://c.example:80'],
            $this->trackers($query, ['priority_trackers' => "udp://D.example:1/announce\r\n\r\nb.example"])
        );
    }
}
