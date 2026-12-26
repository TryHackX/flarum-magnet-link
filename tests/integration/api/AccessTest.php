<?php

namespace TryHackX\MagnetLink\Tests\integration\api;

use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class AccessTest extends MagnetTestCase
{
    private function access(?int $as): string
    {
        return $this->body($this->send($this->request('GET', '/api', $as ? ['authenticatedAs' => $as] : [])))['data']['attributes']['magnetAccess'];
    }

    #[Test]
    public function guests_are_turned_away_unless_the_admin_allows_them(): void
    {
        $token = $this->postMagnet()['token'];

        $response = $this->info($token, null);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('guest_not_allowed', $this->body($response)['error']);
        $this->assertSame('guest_not_allowed', $this->access(null));

        $this->changeSetting('guest_visible', '1');
        $this->assertSame(200, $this->info($token, null)->getStatusCode());
        $this->assertSame('ok', $this->access(null));
    }

    #[Test]
    public function members_need_the_view_permission(): void
    {
        $token = $this->postMagnet()['token'];

        $response = $this->info($token);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame('Some Movie 2020 1080p', $this->body($response)['name']);
        $this->assertSame('ok', $this->access(self::MEMBER));

        $this->takeViewPermission();

        $response = $this->info($token);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('permission_denied', $this->body($response)['error']);
        $this->assertSame('permission_denied', $this->access(self::MEMBER));
    }

    #[Test]
    public function activated_only_turns_away_unconfirmed_members(): void
    {
        $token = $this->postMagnet()['token'];
        $this->changeSetting('activated_only', '1');
        User::query()->whereKey(self::MEMBER)->update(['is_email_confirmed' => 0]);

        $response = $this->info($token);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('email_not_confirmed', $this->body($response)['error']);
        $this->assertSame('email_not_confirmed', $this->access(self::MEMBER));

        $this->assertSame(200, $this->info($token, self::AUTHOR)->getStatusCode());
    }

    #[Test]
    public function an_unknown_or_malformed_token_is_rejected(): void
    {
        $this->postMagnet();

        $this->assertSame(404, $this->info(str_repeat('a', 64))->getStatusCode());
        $this->assertSame(400, $this->api('POST', '/click', ['token' => 'not-a-token'])->getStatusCode());
    }

    #[Test]
    public function the_pages_of_the_panel_are_for_administrators(): void
    {
        foreach ([['GET', '/list'], ['GET', '/bans'], ['DELETE', '/bans/1'], ['POST', '/check'], ['POST', '/reparse']] as [$method, $path]) {
            $this->assertSame(403, $this->api($method, $path, ['text' => 'x'], self::MODERATOR)->getStatusCode(), $path);
        }
    }
}
