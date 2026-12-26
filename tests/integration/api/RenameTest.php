<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class RenameTest extends MagnetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-suspend');
        $this->setting('allow_post_editing', '-1');
    }

    private function rename(array $posted, string $name, ?int $as = self::AUTHOR): ResponseInterface
    {
        return $this->api('POST', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post'], 'custom_name' => $name], $as);
    }

    private function restore(array $posted, ?int $as = self::AUTHOR): ResponseInterface
    {
        return $this->api('DELETE', '/rename', ['token' => $posted['token'], 'post_id' => $posted['post']], $as);
    }

    private function shown(array $posted): array
    {
        return $this->body($this->info($posted['token'], self::MEMBER, ['post_id' => (string) $posted['post']]));
    }

    #[Test]
    public function who_may_edit_the_post_may_name_its_magnet(): void
    {
        $posted = $this->postMagnet();

        $response = $this->rename($posted, 'Not mine', self::MEMBER);
        $this->assertSame([403, 'not_author'], [$response->getStatusCode(), $this->body($response)['error']]);
        $this->assertSame(401, $this->withGuests(fn () => $this->rename($posted, 'x', null)->getStatusCode()));

        $this->assertSame(200, $this->rename($posted, 'x" onmouseover="alert(1)')->getStatusCode());
        $this->assertSame(['x" onmouseover="alert(1)', 'Some Movie 2020 1080p'], [$this->shown($posted)['custom_name'], $this->shown($posted)['name']]);
        $this->assertArrayNotHasKey('custom_name', $this->body($this->info($posted['token'])));

        $this->assertSame(200, $this->rename($posted, 'By a moderator', self::MODERATOR)->getStatusCode());
        $this->assertSame('By a moderator', $this->shown($posted)['custom_name']);

        $restore = $this->restore($posted);
        $this->assertSame([200, ['success' => true]], [$restore->getStatusCode(), $this->body($restore)]);
        $this->assertFalse($this->shown($posted)['has_custom_name']);
    }

    private function withGuests(\Closure $do): mixed
    {
        $this->changeSetting('guest_visible', '1');

        return $do();
    }

    #[Test]
    public function not_after_the_time_for_editing_and_not_when_suspended(): void
    {
        $posted = $this->postMagnet();
        $this->database()->table('users')->where('id', self::AUTHOR)->update(['suspended_until' => '2099-01-01 00:00:00']);
        $this->assertSame(403, $this->rename($posted, 'Suspended')->getStatusCode());
        $this->database()->table('users')->where('id', self::AUTHOR)->update(['suspended_until' => null]);

        $this->database()->table('settings')->where('key', 'allow_post_editing')->update(['value' => '10']);
        $this->make(\Flarum\Settings\SettingsRepositoryInterface::class)->set('allow_post_editing', '10');
        $this->assertSame(200, $this->rename($posted, 'In time')->getStatusCode());
        $this->database()->table('posts')->where('id', $posted['post'])->update(['created_at' => '2020-01-01 00:00:00']);
        $this->assertSame(403, $this->rename($posted, 'Too late')->getStatusCode());
        $this->assertSame('In time', $this->shown($posted)['custom_name']);
    }

    #[Test]
    public function only_a_magnet_of_that_post_and_only_with_the_right_to_see_it(): void
    {
        $posted = $this->postMagnet();
        $foreign = $this->postMagnet($this->uri('Secret film', str_repeat('b', 40)), self::MEMBER);

        $this->assertSame(404, $this->rename(['token' => $foreign['token'], 'post' => $posted['post']], 'x')->getStatusCode());

        $this->takeViewPermission();

        foreach ([$this->rename($posted, 'x'), $this->restore($posted), $this->restore(['token' => $foreign['token'], 'post' => $posted['post']])] as $response) {
            $this->assertSame(403, $response->getStatusCode());
            $this->assertSame('permission_denied', $this->body($response)['error']);
            $this->assertStringNotContainsString('Secret', (string) $response->getBody());
        }
    }

    #[Test]
    public function the_length_limit_counts_characters_and_nothing_visible_is_no_name(): void
    {
        $posted = $this->postMagnet();

        $this->assertSame(200, $this->rename($posted, str_repeat('ą', 500))->getStatusCode());
        $this->assertSame(400, $this->rename($posted, str_repeat('ą', 501))->getStatusCode());
        $this->assertSame(200, $this->rename($posted, '0')->getStatusCode());
        $this->assertSame(400, $this->rename($posted, "\u{200B}\u{00A0} ")->getStatusCode());
        $this->assertSame('0', $this->shown($posted)['custom_name']);
    }
}
