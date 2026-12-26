<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class SortTest extends MagnetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $topic = fn (int $id, ?int $seeders): array => ['id' => $id, 'title' => "Topic $id", 'user_id' => self::AUTHOR, 'first_post_id' => $id, 'last_post_id' => $id, 'comment_count' => 1, 'last_post_number' => 1, 'has_magnet_links' => 1, 'magnet_seeders' => $seeders, 'created_at' => '2024-01-0'.$id.' 00:00:00', 'last_posted_at' => '2024-01-0'.$id.' 00:00:00'];
        $post = fn (int $id, int $discussion, int $number = 1): array => ['id' => $id, 'discussion_id' => $discussion, 'user_id' => self::AUTHOR, 'type' => 'comment', 'number' => $number, 'content' => '<t><p>x</p></t>', 'created_at' => '2024-01-01 00:00:00'];
        $magnet = fn (int $id): array => ['id' => $id, 'token' => str_repeat((string) $id, 64), 'info_hash' => str_repeat((string) $id, 40), 'magnet_uri' => "magnet:?$id", 'name' => "Film $id"];
        $clicks = fn (int $post, int $magnet, int $count, ?string $last): array => ['post_id' => $post, 'magnet_link_id' => $magnet, 'clicks' => $count, 'last_clicked_at' => $last];

        $this->prepareDatabase([
            Discussion::class => [$topic(1, 5), $topic(2, null), $topic(3, 9), $topic(4, null)],
            Post::class => [$post(1, 1), $post(2, 2), $post(3, 3), $post(4, 4), $post(5, 1, 2)],
            'magnet_links' => [$magnet(1), $magnet(2)],
            'magnet_post_clicks' => [
                $clicks(1, 1, 3, '2024-02-01 00:00:00'),
                $clicks(5, 1, 2, '2024-02-09 00:00:00'),
                $clicks(2, 1, 4, '2024-02-05 00:00:00'),
                $clicks(2, 2, 3, '2024-02-04 00:00:00'),
                $clicks(3, 1, 0, null),
                $clicks(4, 2, 6, '2024-02-03 00:00:00'),
            ],
        ]);
    }

    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function sorts(): array
    {
        return [
            'all clicks of the topic' => ['-magnetClicksTotal', [2, 4, 1, 3]],
            'least clicks' => ['magnetClicksTotal', [3, 1, 4, 2]],
            'the most clicked magnet, counted in the whole topic' => ['-magnetClicksMax', [4, 1, 2, 3]],
            'the least clicked magnet' => ['magnetClicksMax', [3, 2, 1, 4]],
            'clicked lately' => ['-magnetLastClicked', [1, 2, 4, 3]],
            'most seeders' => ['-magnetSeeders', [3, 1, 4, 2]],
            'least seeders, unknown at the end' => ['magnetSeeders', [1, 3, 4, 2]],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[Test]
    #[DataProvider('sorts')]
    public function topics_go_in_the_right_order(string $sort, array $expected): void
    {
        foreach ([[], ['filter' => ['author' => 'author']]] as $filter) {
            $response = $this->send($this->request('GET', '/api/discussions', ['authenticatedAs' => self::MEMBER])->withQueryParams(['sort' => $sort] + $filter));

            $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
            $this->assertSame($expected, array_map(fn (array $topic): int => (int) $topic['id'], $this->body($response)['data']));
        }
    }

    #[Test]
    public function seeders_on_the_list_only_when_it_is_on_and_only_with_access(): void
    {
        $seeders = fn (?int $as): array => array_map(
            fn (array $topic): ?int => $topic['attributes']['magnetSeeders'] ?? null,
            $this->body($this->send($this->request('GET', '/api/discussions', $as ? ['authenticatedAs' => $as] : [])->withQueryParams(['sort' => 'createdAt'])))['data']
        );

        $nothing = [null, null, null, null];
        $this->assertSame($nothing, $seeders(self::MEMBER));

        $this->changeSetting('list_seeders', '1');
        $this->assertSame([5, null, 9, null], $seeders(self::MEMBER));
        $this->assertSame($nothing, $seeders(null));

        $this->takeViewPermission();
        $this->assertSame($nothing, $seeders(self::MEMBER));
    }
}
