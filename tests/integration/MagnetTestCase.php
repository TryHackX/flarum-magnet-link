<?php

namespace TryHackX\MagnetLink\Tests\integration;

use Carbon\Carbon;
use Flarum\Group\PermissionCache;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\Testing\integration\RefreshesFormatterCache;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Tester\CommandTester;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\PostClicks;
use TryHackX\MagnetLink\Stats\TrackerScraper;
use TryHackX\MagnetLink\Support\HostResolver;

abstract class MagnetTestCase extends TestCase
{
    use RefreshesFormatterCache;

    protected const ADMIN = 1;
    protected const AUTHOR = 2;
    protected const MEMBER = 3;
    protected const MODERATOR = 4;

    protected const HASH = '0123456789abcdef0123456789abcdef01234567';
    protected const MAGNET = 'magnet:?xt=urn:btih:' . self::HASH . '&dn=Some.Movie_2020+1080p&tr=http%3A%2F%2Fa.example%2Fannounce';

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('tryhackx-magnet-link');

        $this->prepareDatabase([
            User::class => [
                ['id' => self::AUTHOR, 'username' => 'author', 'email' => 'author@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::MEMBER, 'username' => 'member', 'email' => 'member@machine.local', 'is_email_confirmed' => 1],
                ['id' => self::MODERATOR, 'username' => 'moderator', 'email' => 'moderator@machine.local', 'is_email_confirmed' => 1],
            ],
            'group_user' => [['user_id' => self::MODERATOR, 'group_id' => 4]],
        ]);

        FakeTrackers::$answers = ['a.example' => [4, 10, 2]];
        FakeTrackers::$asked = [];
    }

    protected function app()
    {
        $new = ! $this->app;
        $app = parent::app();

        if ($new) {
            $app->getContainer()->bind(TrackerScraper::class, FakeTrackers::class);
            $app->getContainer()->bind(HostResolver::class, fn ($container) => new class($container->make('cache.store')) extends HostResolver {
                protected function lookup(string $host): array
                {
                    return str_ends_with($host, '.example') ? ['93.184.216.34'] : [];
                }
            });
        }

        return $app;
    }

    protected function make(string $class): object
    {
        return $this->app()->getContainer()->make($class);
    }

    protected function uri(string $name, string $hash = self::HASH, string $tracker = 'a.example'): string
    {
        return 'magnet:?xt=urn:btih:' . $hash . '&dn=' . rawurlencode($name) . '&tr=' . rawurlencode("http://$tracker/announce");
    }

    /**
     * @return array{discussion: int, post: int, token: string}
     */
    protected function postMagnet(string $magnet = self::MAGNET, int $as = self::AUTHOR): array
    {
        $posted = $this->postText("Grab it:\n\n[magnet]{$magnet}[/magnet]", $as);
        $magnetLink = MagnetLink::query()->where('magnet_uri', $magnet)->first();
        $this->assertNotNull($magnetLink, 'the magnet was not stored as posted');

        return $posted + ['token' => $magnetLink->token];
    }

    /**
     * @return array{discussion: int, post: int}
     */
    protected function postText(string $text, int $as = self::AUTHOR): array
    {
        $this->database()->table('posts')->update(['created_at' => '2020-01-01 00:00:00']);

        $response = $this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'discussions', 'attributes' => ['title' => 'A magnet topic', 'content' => $text]]],
        ]));
        $this->assertSame(201, $response->getStatusCode(), (string) $response->getBody());
        $discussionId = (int) $this->body($response)['data']['id'];

        return ['discussion' => $discussionId, 'post' => (int) $this->database()->table('posts')->where('discussion_id', $discussionId)->value('id')];
    }

    protected function editPost(int $postId, string $text, int $as = self::ADMIN): void
    {
        $response = $this->send($this->request('PATCH', '/api/posts/' . $postId, [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'posts', 'id' => (string) $postId, 'attributes' => ['content' => $text]]],
        ]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    protected function changeSetting(string $key, string $value): void
    {
        $this->make(SettingsRepositoryInterface::class)->set('tryhackx-magnet-link.' . $key, $value);
    }

    protected function takeViewPermission(): void
    {
        $this->database()->table('group_permission')->where('permission', 'tryhackx-magnet-link.viewMagnetLinks')->delete();
        $this->make(PermissionCache::class)->flush();
    }

    protected function api(string $method, string $path, array $json = [], ?int $as = self::MEMBER, array $query = []): ResponseInterface
    {
        $request = $this->request($method, '/api/magnet' . $path, ($as ? ['authenticatedAs' => $as] : []) + ($json ? ['json' => $json] : []));

        return $this->send(($query ? $request->withQueryParams($query) : $request)->withAttribute('bypassCsrfToken', true));
    }

    protected function info(string $token, ?int $as = self::MEMBER, array $query = []): ResponseInterface
    {
        return $this->api('GET', '/info/' . $token, [], $as, $query);
    }

    protected function click(array $posted, int $as = self::MEMBER): array
    {
        return $this->body($this->api('POST', '/click', ['token' => $posted['token'], 'post_id' => $posted['post']], $as));
    }

    protected function insertClicks(string $token, ?int $postId, int $count, string $when = '-3 days', ?int $userId = null): void
    {
        $id = MagnetLink::findByToken($token)->id;

        for ($i = 0; $i < $count; $i++) {
            $this->database()->table('magnet_clicks')->insert(['magnet_link_id' => $id, 'ip_address' => "10.1.$i.7", 'user_id' => $userId, 'post_id' => $postId, 'click_time' => date('Y-m-d H:i:s', strtotime($when))]);
        }

        $this->database()->table('magnet_links')->where('id', $id)->increment('click_count', $count);

        if ($postId !== null) {
            $this->make(PostClicks::class)->add($postId, $id, $count, Carbon::parse($when));
        }
    }

    /**
     * @return array{int, string} exit code and output
     */
    protected function console(string $command, array $options = []): array
    {
        $tester = new CommandTester($this->make($command));

        return [$tester->execute($options), $tester->getDisplay()];
    }

    protected function body(ResponseInterface $response): array
    {
        return json_decode((string) $response->getBody(), true) ?? [];
    }
}
