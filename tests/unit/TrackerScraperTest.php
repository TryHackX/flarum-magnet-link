<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Stats\OwnTracker;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerScraper;

class TrackerScraperTest extends ScraperTestCase
{
    #[Test]
    public function the_same_torrent_with_other_trackers_has_its_own_numbers(): void
    {
        $this->answers = ['honest.example' => [4, 10, 2], 'liar.example' => [999999, 0, 0]];
        $scraper = $this->scraper();

        $this->assertSame(999999, $scraper->state($this->magnet('liar.example'), $this->limits())['seeders']);
        $this->assertSame(4, $scraper->state($this->magnet('honest.example'), $this->limits())['seeders']);
        $this->assertSame(4, $scraper->state($this->magnet('honest.example'), $this->limits())['seeders']);
        $this->assertSame(['liar.example', 'honest.example'], $this->asked, 'the second look comes from the cache');
    }

    #[Test]
    public function a_call_without_time_says_so_and_leaves_nothing_behind(): void
    {
        $this->answers = ['a.example' => [4, 10, 2]];
        $scraper = $this->scraper();

        $this->assertSame('not_checked', $scraper->state($this->magnet('a.example'), new ScrapeLimits(0, 12, 2))['error_type']);
        $this->assertSame([], $this->asked);
        $this->assertSame(4, $scraper->state($this->magnet('a.example'), $this->limits())['seeders']);
    }

    #[Test]
    public function downloading_without_sharing_is_zero_seeders(): void
    {
        $this->answers = ['a.example' => [0, 100, 5]];

        $state = $this->scraper()->state($this->magnet('a.example'), $this->limits());

        $this->assertSame([true, 0, 5, 100], [$state['success'], $state['seeders'], $state['leechers'], $state['completed']]);
    }

    #[Test]
    public function an_answer_about_nobody_is_not_silence(): void
    {
        $this->answers = ['quiet.example' => null, 'empty.example' => [0, 0, 0]];

        $this->assertSame('no_peers', $this->scraper()->state($this->magnet('quiet.example', 'empty.example'), $this->limits())['error_type']);
        $this->assertSame('no_response', $this->scraper()->state($this->magnet('quiet.example'), $this->limits())['error_type']);
    }

    #[Test]
    public function a_failed_refresh_keeps_the_good_numbers_for_everyone(): void
    {
        $this->answers = ['a.example' => [4, 10, 2]];
        $scraper = $this->scraper();
        $magnet = $this->magnet('a.example');
        $scraper->state($magnet, $this->limits());

        $this->answers = [];
        $scraper->state($magnet, $this->limits(), true);

        $this->assertSame(2, count($this->asked));
        $this->assertSame(4, $scraper->state($magnet, $this->limits())['seeders']);
        $this->assertSame(2, count($this->asked));
    }

    #[Test]
    public function many_readers_of_a_dead_torrent_ask_once(): void
    {
        $scraper = $this->scraper();
        $magnet = $this->magnet(...array_map(fn (int $i): string => "dead$i.example", range(1, 12)));

        for ($reader = 0; $reader < 3; $reader++) {
            $this->assertSame('no_response', $scraper->state($magnet, $this->limits())['error_type']);
        }

        $this->assertCount(12, $this->asked);
    }

    #[Test]
    public function silence_in_the_short_time_of_the_tooltip_does_not_stop_the_topic(): void
    {
        $scraper = $this->scraper();
        $magnet = $this->magnet('slow.example');

        $this->assertSame('no_response', $scraper->state($magnet, $this->limits(4))['error_type']);
        $this->answers = ['slow.example' => [7, 1, 1]];
        $this->assertSame('no_response', $scraper->state($magnet, $this->limits(4))['error_type']);
        $this->assertSame(7, $scraper->state($magnet, $this->limits(15))['seeders']);
    }

    #[Test]
    public function all_trackers_together_or_the_first_one_that_answers(): void
    {
        $this->answers = ['a.example' => [10, 100, 2], 'b.example' => [20, 300, 4]];
        $magnet = $this->magnet('a.example', 'b.example');

        $first = $this->scraper()->state($magnet, $this->limits());
        $this->assertSame([10, ['a.example']], [$first['seeders'], $first['sources']]);

        $mean = $this->scraper(['check_all' => '1'])->state($magnet, $this->limits());
        $this->assertSame([15, 3, 200, ['a.example', 'b.example']], [$mean['seeders'], $mean['leechers'], $mean['completed'], $mean['sources']]);

        $most = $this->scraper(['check_all' => '1', 'display_type' => 'max_all'])->state($magnet, $this->limits());
        $this->assertSame([20, 4, 300], [$most['seeders'], $most['leechers'], $most['completed']]);

        $mixed = $this->scraper(['check_all' => '1', 'display_type' => 'average_max_downloads'])->state($magnet, $this->limits());
        $this->assertSame([15, 300], [$mixed['seeders'], $mixed['completed']]);
    }

    #[Test]
    public function private_and_unknown_hosts_are_not_asked(): void
    {
        $state = $this->scraper()->state($this->magnet('tracker.internal', 'tracker.missing', '127.0.0.1'), $this->limits());

        $this->assertSame('no_http_trackers', $state['error_type']);
        $this->assertSame([], $this->asked);
    }

    #[Test]
    public function the_own_tracker_answers_first_and_for_all_at_once(): void
    {
        $this->answers = ['127.0.0.1' => [12, 5, 1], 'a.example' => [3, 1, 1]];
        $scraper = $this->scraper(['own_tracker' => 'http://127.0.0.1:6969/scrape']);

        $states = $scraper->known([$this->magnet('a.example'), $this->magnet('b.example')->forceFill(['id' => 2])], $this->limits());

        $this->assertSame([12, 12], array_column($states, 'seeders'));
        $this->assertSame([OwnTracker::NAME], $states[1]['sources'], 'the internal address is not shown to readers');
        $this->assertSame(['127.0.0.1'], $this->asked);
    }

    #[Test]
    public function what_the_own_tracker_does_not_know_goes_the_usual_way_and_its_silence_makes_a_break(): void
    {
        $this->answers = ['127.0.0.1' => [0, 0, 0], 'a.example' => [3, 1, 1]];
        $settings = ['own_tracker' => 'http://127.0.0.1:6969/scrape'];
        $this->assertSame(3, $this->scraper($settings)->state($this->magnet('a.example'), $this->limits())['seeders']);

        $this->cache->clear();
        $this->asked = [];
        $this->answers = ['a.example' => [3, 1, 1], 'b.example' => [2, 1, 1]];
        $scraper = $this->scraper($settings);
        $this->assertSame(3, $scraper->state($this->magnet('a.example'), $this->limits())['seeders']);
        $this->assertSame(2, $scraper->state($this->magnet('b.example'), $this->limits())['seeders']);
        $this->assertSame(['127.0.0.1', 'a.example', 'b.example'], $this->asked);
    }

    #[Test]
    public function every_slot_taken_means_busy_and_busy_is_not_remembered(): void
    {
        $this->answers = ['a.example' => [4, 10, 2]];
        $scraper = $this->scraper(['scrape_max_concurrent' => '2']);
        $held = $this->holdSlots(2);

        $this->assertSame('busy', $scraper->state($this->magnet('a.example'), $this->limits())['error_type']);

        $held[0]->release();
        $this->assertSame(4, $scraper->state($this->magnet('a.example'), $this->limits())['seeders']);
        $held[1]->release();

        foreach ($this->holdSlots(2) as $lock) {
            $lock->release();
        }
    }

    #[Test]
    public function a_remembered_answer_and_a_link_without_trackers_need_no_slot(): void
    {
        $this->answers = ['a.example' => [4, 10, 2]];
        $scraper = $this->scraper(['scrape_max_concurrent' => '1']);
        $scraper->state($this->magnet('a.example'), $this->limits());
        $this->holdSlots(1);

        $this->assertSame(4, $scraper->state($this->magnet('a.example'), $this->limits())['seeders']);
        $this->assertSame('no_trackers', $scraper->state($this->magnet(), $this->limits())['error_type']);
    }

    #[Test]
    public function an_empty_or_zero_number_of_slots_is_the_usual_one(): void
    {
        foreach (['', '0'] as $value) {
            $this->cache->clear();
            $scraper = $this->scraper(['scrape_max_concurrent' => $value, 'cache_enabled' => '']);
            $this->answers = ['a.example' => [4, 10, 2]];

            $held = $this->holdSlots(TrackerScraper::DEFAULT_SLOTS - 1);
            $this->assertSame(4, $scraper->state($this->magnet('a.example'), $this->limits())['seeders']);

            $last = $this->cache->getStore()->lock('tryhackx-magnet-link.scrape-slot.'.(TrackerScraper::DEFAULT_SLOTS - 1), 60);
            $this->assertTrue($last->get());
            $this->assertSame('busy', $scraper->state($this->magnet('a.example'), $this->limits())['error_type']);

            array_map(fn ($lock) => $lock->release(), [...$held, $last]);
        }
    }
}
