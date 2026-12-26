<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\MagnetReparser;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class PostingTest extends MagnetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-markdown');
    }

    private function postAs(int $postId, int $userId = self::MEMBER): array
    {
        $response = $this->send($this->request('GET', '/api/posts/' . $postId, ['authenticatedAs' => $userId]));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());

        return $this->body($response)['data']['attributes'];
    }

    private function assertCards(int $count, string $html): void
    {
        $this->assertSame($count, preg_match_all('/data-token="[a-f0-9]{64}"/', $html), $html);
        $this->assertStringNotContainsString('magnet:?', $html);
        $this->assertStringNotContainsStringIgnoringCase(self::HASH, $html);
    }

    #[Test]
    public function a_posted_magnet_shows_only_its_token(): void
    {
        $posted = $this->postMagnet();

        $post = $this->postAs($posted['post']);
        $this->assertStringContainsString('data-token="' . $posted['token'] . '"', $post['contentHtml']);
        $this->assertCards(1, $post['contentHtml']);
        $this->assertArrayNotHasKey('content', $post, 'the source is only for those who can edit the post');
        $this->assertStringContainsString(self::MAGNET, $this->postAs($posted['post'], self::ADMIN)['content']);

        $magnet = MagnetLink::findByToken($posted['token']);
        $this->assertSame(['Some Movie 2020 1080p', strtoupper(self::HASH)], [$magnet->name, $magnet->info_hash]);
        $this->assertSame(0, (int) $this->database()->table('magnet_post_clicks')->where(['post_id' => $posted['post'], 'magnet_link_id' => $magnet->id])->value('clicks'));

        $discussion = $this->send($this->request('GET', '/api/discussions/' . $posted['discussion'], ['authenticatedAs' => self::MEMBER]));
        $this->assertTrue($this->body($discussion)['data']['attributes']['hasMagnetLinks']);
    }

    public static function forms(): array
    {
        $plain = 'magnet:?xt=urn:btih:' . self::HASH . '&dn=Some_Movie_*x*&tr=http://a.example/announce';
        $v2 = 'magnet:?xt=urn:btmh:1220' . str_repeat('ab', 32) . '&dn=New';

        return [
            'markup inside the link' => ["[magnet]{$plain}[/magnet]", $plain],
            'the tag with a value' => ["[magnet=1]{$plain}[/magnet]", $plain],
            'a plain link in a sentence' => ["Take it: {$plain}. Good?", $plain],
            'a plain link in brackets' => ["({$plain})", $plain],
            'a plain link that ends the post' => ["x\n{$plain}", $plain],
            'square brackets in the name' => ['magnet:?xt=urn:btih:' . self::HASH . '&dn=[TGx]Film&tr=a', 'magnet:?xt=urn:btih:' . self::HASH . '&dn=[TGx]Film&tr=a'],
            'brackets at the end' => ["({$plain}&x=(2020)[TGx]).", "{$plain}&x=(2020)[TGx]"],
            'inside a tag that does not take it' => ["[url={$plain}]name[/url]", $plain],
            'an opening bracket without the closing one' => ["{$plain}&x=[TGx&tr=b x", "{$plain}&x=[TGx&tr=b"],
            'a torrent of version 2' => ["[magnet]{$v2}[/magnet]", $v2],
            'a link copied from the source of a page' => ['[magnet]' . str_replace('&', '&amp;', self::MAGNET) . '[/magnet]', self::MAGNET],
        ];
    }

    #[Test]
    #[DataProvider('forms')]
    public function every_way_of_writing_a_link_gives_a_card(string $text, string $link): void
    {
        $posted = $this->postText($text);

        $html = $this->postAs($posted['post'])['contentHtml'];
        $this->assertCards(1, $html);
        $this->assertStringNotContainsString('a.example', $html);
        $this->assertSame([$link], $this->database()->table('magnet_links')->pluck('magnet_uri')->all());
        $this->assertSame($text, $this->postAs($posted['post'], self::ADMIN)['content'], 'the author sees what they wrote');
    }

    #[Test]
    public function code_stays_code_and_a_bad_link_is_a_bad_card(): void
    {
        $code = $this->postText("```\n" . self::MAGNET . "\n```");
        $this->assertStringContainsString('magnet:?xt', $this->postAs($code['post'])['contentHtml']);

        $bad = $this->postText('[magnet]magnet:?dn=nothing[/magnet]');
        $this->assertStringContainsString('data-token="invalid"', $this->postAs($bad['post'])['contentHtml']);
        $this->assertSame(0, $this->database()->table('magnet_links')->count());
    }

    #[Test]
    public function plain_links_stay_text_when_the_admin_wants_so(): void
    {
        $this->setting('tryhackx-magnet-link.autolink_enabled', '');

        $posted = $this->postText('Take it: ' . self::MAGNET);

        $this->assertStringContainsString('magnet:?', $this->postAs($posted['post'])['contentHtml']);
        $this->assertSame(0, $this->database()->table('magnet_links')->count());

        $link = 'magnet:?xt=urn:btih:' . self::HASH . '&dn=Some_Movie_*x*&tr=http://a.example/announce';
        $html = $this->postAs($this->postText("[magnet]{$link}[/magnet] and *more*")['post'])['contentHtml'];
        $this->assertCards(1, $html);
        $this->assertStringNotContainsString('a.example', $html);
        $this->assertStringContainsString('<em>more</em>', $html);
        $this->assertSame([$link], $this->database()->table('magnet_links')->pluck('magnet_uri')->all());

        $open = $this->postAs($this->postText('[magnet]never closed *text*')['post'])['contentHtml'];
        $this->assertStringContainsString('[magnet]never closed <em>text</em>', $open);
    }

    #[Test]
    public function many_magnets_in_a_post_are_read_with_one_query(): void
    {
        $posted = $this->postText(implode("\n\n", array_map(fn (int $i): string => '[magnet]' . $this->uri("Film $i", str_pad(dechex($i), 40, '0', STR_PAD_LEFT)) . '[/magnet]', range(1, 12))));
        $connection = $this->database();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $this->assertCards(12, $this->postAs($posted['post'])['contentHtml']);

        $this->assertCount(1, array_filter($connection->getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'magnet_links')));
    }

    #[Test]
    public function old_posts_become_cards_when_they_are_read_again(): void
    {
        $closed = 'magnet:?xt=urn:btih:' . self::HASH . '&amp;dn=A&amp;tr=<URL url="http://a.example/announce">http://a.example/announce</URL>';
        $this->prepareDatabase([
            Discussion::class => [
                ['id' => 1, 'title' => 'Closed at once', 'user_id' => self::AUTHOR, 'first_post_id' => 1, 'comment_count' => 1, 'last_post_number' => 1],
                ['id' => 2, 'title' => 'Plain link', 'user_id' => self::AUTHOR, 'first_post_id' => 2, 'comment_count' => 1, 'last_post_number' => 1],
                ['id' => 3, 'title' => 'Only code', 'user_id' => self::AUTHOR, 'first_post_id' => 3, 'comment_count' => 1, 'last_post_number' => 1],
            ],
            Post::class => [
                ['id' => 1, 'discussion_id' => 1, 'user_id' => self::AUTHOR, 'type' => 'comment', 'number' => 1, 'content' => '<r><p><MAGNET>[magnet]</MAGNET>' . $closed . '[/magnet]</p></r>'],
                ['id' => 2, 'discussion_id' => 2, 'user_id' => self::AUTHOR, 'type' => 'comment', 'number' => 1, 'content' => '<t><p>Old ' . str_replace('&', '&amp;', self::MAGNET) . '</p></t>'],
                ['id' => 3, 'discussion_id' => 3, 'user_id' => self::AUTHOR, 'type' => 'comment', 'number' => 1, 'content' => '<r><p><C><s>`</s>' . str_replace('&', '&amp;', self::MAGNET) . '<e>`</e></C></p></r>'],
            ],
        ]);
        $reparser = $this->make(MagnetReparser::class);
        $titles = [];

        $this->assertSame(2, $reparser->reparse(true, function ($post) use (&$titles): void {
            $titles[] = $post->discussion->title;
        }));
        $this->assertSame(['Closed at once', 'Plain link'], $titles);
        $this->assertStringContainsString('magnet:?', $this->postAs(2)['contentHtml'], 'a dry run changes nothing');

        $this->assertSame(2, $reparser->reparse());
        $this->assertCards(1, $this->postAs(1)['contentHtml']);
        $this->assertCards(1, $this->postAs(2)['contentHtml']);
        $this->assertStringContainsString('magnet:?', $this->postAs(3)['contentHtml']);
        $this->assertSame([1, 1, 0], $this->database()->table('discussions')->orderBy('id')->pluck('has_magnet_links')->map(fn ($flag): int => (int) $flag)->all());

        $this->assertSame(0, $reparser->reparse());
    }

    #[Test]
    public function a_corrected_link_keeps_its_clicks_and_its_name(): void
    {
        $posted = $this->postMagnet($this->uri('Film'));
        $elsewhere = $this->postMagnet($this->uri('Film'), self::MEMBER);
        $this->insertClicks($posted['token'], $posted['post'], 3);
        $this->insertClicks($posted['token'], $elsewhere['post'], 2);
        $this->api('POST', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post'], 'custom_name' => 'My name'], self::ADMIN);

        $better = $this->uri('Film', tracker: 'b.example');
        $this->editPost($posted['post'], "[magnet]{$better}[/magnet]");

        $new = $this->body($this->info(MagnetLink::query()->where('magnet_uri', $better)->value('token'), self::MEMBER, ['post_id' => (string) $posted['post']]));
        $this->assertSame([3, 'My name'], [$new['click_count'], $new['custom_name']]);

        $old = $this->body($this->info($posted['token'], self::MEMBER, ['post_id' => (string) $elsewhere['post']]));
        $this->assertSame([2, false], [$old['click_count'], $old['has_custom_name']]);
    }

    #[Test]
    public function the_whole_counter_moves_when_nobody_else_has_the_old_link(): void
    {
        $posted = $this->postMagnet($this->uri('Film'));
        $this->insertClicks($posted['token'], $posted['post'], 3);
        $this->insertClicks($posted['token'], null, 1);
        $this->database()->table('magnet_links')->update(['click_count' => 50]);

        $better = $this->uri('Better film');
        $this->editPost($posted['post'], "[magnet]{$better}[/magnet]");

        $this->assertSame([0, 50], $this->database()->table('magnet_links')->orderBy('id')->pluck('click_count')->map(fn ($count): int => (int) $count)->all());
        $this->assertSame(4, $this->database()->table('magnet_clicks')->where('magnet_link_id', MagnetLink::query()->where('magnet_uri', $better)->value('id'))->count());
    }

    #[Test]
    public function another_torrent_starts_from_zero(): void
    {
        $posted = $this->postMagnet($this->uri('Film'));
        $this->insertClicks($posted['token'], $posted['post'], 3);
        $this->api('POST', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post'], 'custom_name' => 'My name'], self::ADMIN);

        $other = $this->uri('Other', str_repeat('c', 40));
        $this->editPost($posted['post'], "[magnet]{$other}[/magnet]");

        $new = $this->body($this->info(MagnetLink::query()->where('magnet_uri', $other)->value('token'), self::MEMBER, ['post_id' => (string) $posted['post']]));
        $this->assertSame([0, false], [$new['click_count'], $new['has_custom_name']]);
    }
}
