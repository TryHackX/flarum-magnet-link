<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\FakeTrackers;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class TooltipTest extends MagnetTestCase
{
    private function magnets(int $discussionId): array
    {
        $response = $this->api('GET', '/discussion/' . $discussionId);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->body($response)['magnets'];
    }

    private function reply(int $discussionId, string $text): int
    {
        $this->database()->table('posts')->update(['created_at' => '2020-01-01 00:00:00']);
        $response = $this->send($this->request('POST', '/api/posts', [
            'authenticatedAs' => self::AUTHOR,
            'json' => ['data' => ['type' => 'posts', 'attributes' => ['content' => $text], 'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => (string) $discussionId]]]]],
        ]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());

        return (int) $this->body($response)['data']['id'];
    }

    #[Test]
    public function the_tooltip_has_names_and_numbers_but_no_way_to_the_link(): void
    {
        $posted = $this->postMagnet();
        $this->insertClicks($posted['token'], $posted['post'], 5);

        $response = $this->api('GET', '/discussion/' . $posted['discussion']);
        [$magnet] = $this->body($response)['magnets'];

        $this->assertSame(['Some Movie 2020 1080p', 5, 4], [$magnet['name'], $magnet['click_count'], $magnet['scrape']['seeders']]);
        $this->assertStringNotContainsStringIgnoringCase(self::HASH, (string) $response->getBody());
        $this->assertStringNotContainsString($posted['token'], (string) $response->getBody());
    }

    #[Test]
    public function first_magnets_of_the_topic_each_once_and_not_more_than_the_limit(): void
    {
        $hash = fn (int $i): string => str_pad(dechex($i), 40, '0', STR_PAD_LEFT);
        $posted = $this->postText('No magnet yet');
        $late = $this->reply($posted['discussion'], implode("\n\n", array_map(fn (int $i): string => '[magnet]' . $this->uri("Film $i", $hash($i)) . '[/magnet]', [2, 1, 2])));
        $this->reply($posted['discussion'], '[magnet]' . $this->uri('Film 1', $hash(1)) . '[/magnet] [magnet]' . $this->uri('Film 3', $hash(3)) . '[/magnet] [magnet]' . $this->uri('Film 4', $hash(4)) . '[/magnet]');
        $this->api('POST', '/rename', ['token' => $this->database()->table('magnet_links')->where('name', 'Film 2')->value('token'), 'post_id' => $late, 'custom_name' => 'Better name'], self::ADMIN);

        $magnets = $this->magnets($posted['discussion']);
        $this->assertSame(['Film 2', 'Film 1', 'Film 3'], array_column($magnets, 'name'));
        $this->assertSame('Better name', $magnets[0]['custom_name']);

        $this->changeSetting('tooltip_max_magnets', '1');
        $this->assertSame(['Film 2'], array_column($this->magnets($posted['discussion']), 'name'));

        $this->changeSetting('tooltip_max_magnets', '0');
        $this->assertCount(4, $this->magnets($posted['discussion']));
    }

    #[Test]
    public function trackers_that_are_silent_do_not_hide_the_magnet(): void
    {
        FakeTrackers::$answers = [];
        $posted = $this->postMagnet();

        [$magnet] = $this->magnets($posted['discussion']);

        $this->assertSame(['Some Movie 2020 1080p', false, 'no_response'], [$magnet['name'], $magnet['scrape']['success'], $magnet['scrape']['error_type']]);
    }

    #[Test]
    public function hidden_topics_and_a_switched_off_tooltip_say_nothing(): void
    {
        $posted = $this->postMagnet();
        Discussion::query()->whereKey($posted['discussion'])->update(['hidden_at' => Carbon::now(), 'hidden_user_id' => 1]);
        $this->assertSame([], $this->magnets($posted['discussion']));

        $this->changeSetting('tooltip_enabled', '');
        $this->assertSame('feature_disabled', $this->body($this->api('GET', '/discussion/' . $posted['discussion']))['error']);
    }
}
