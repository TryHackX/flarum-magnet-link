<?php

namespace TryHackX\MagnetLink\Tests\unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Stats\RefreshLimiter;

class RefreshLimiterTest extends TestCase
{
    private function limiter(array $settings = []): RefreshLimiter
    {
        return new RefreshLimiter(new FakeSettings($settings + ['refresh_cooldown' => '30', 'refresh_limit_count' => '2', 'refresh_limit_window' => '600']), new Repository(new ArrayStore()));
    }

    #[Test]
    public function a_break_for_the_magnet_and_a_limit_for_the_person(): void
    {
        $limiter = $this->limiter();

        $this->assertTrue($limiter->tryConsume('a', '1.1.1.1')['allowed']);
        $this->assertSame('cooldown', $limiter->tryConsume('a', '2.2.2.2')['reason']);
        $this->assertTrue($limiter->tryConsume('b', '1.1.1.1')['allowed']);
        $this->assertSame('quota', $limiter->tryConsume('c', '1.1.1.1')['reason']);
        $this->assertTrue($limiter->tryConsume('c', '2.2.2.2')['allowed']);
    }

    #[Test]
    public function what_did_not_reach_a_tracker_is_given_back(): void
    {
        $limiter = $this->limiter();

        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($limiter->tryConsume('a', '1.1.1.1')['allowed']);
            $limiter->refund('a', '1.1.1.1');
        }
    }

    #[Test]
    public function zero_switches_a_limit_off(): void
    {
        $limiter = $this->limiter(['refresh_cooldown' => '0', 'refresh_limit_count' => '0']);

        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($limiter->tryConsume('a', '1.1.1.1')['allowed']);
        }
    }
}
