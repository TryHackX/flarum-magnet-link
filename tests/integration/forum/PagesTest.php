<?php

namespace TryHackX\MagnetLink\Tests\integration\forum;

use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class PagesTest extends MagnetTestCase
{
    private function styles(string $frontend): string
    {
        return implode('', array_map(file_get_contents(...), glob($this->tmpDir()."/public/assets/$frontend*.css") ?: []));
    }

    #[Test]
    public function pages_open_and_styles_compile(): void
    {
        $this->assertSame(200, $this->send($this->request('GET', '/'))->getStatusCode());

        $forum = $this->styles('forum');
        $this->assertStringContainsString('body.magnet-mobile-style a.MagnetLink-name', $forum);
        $this->assertStringContainsString(".MagnetLink[data-token=''] .MagnetLink-placeholder::after", str_replace('"', "'", $forum));
        $this->assertStringContainsString('clamp(12px, 3.2vw, 13px)', $forum);
        $this->assertDoesNotMatchRegularExpression('/\w+body\./', $forum);
    }

    #[Test]
    public function the_secret_salt_never_reaches_the_panel(): void
    {
        $this->postMagnet();

        $page = $this->send($this->request('GET', '/admin', ['authenticatedAs' => self::ADMIN]));
        $salt = $this->database()->table('settings')->where('key', 'tryhackx-magnet-link.token_salt')->value('value');

        $this->assertSame(200, $page->getStatusCode());
        $this->assertSame(64, strlen((string) $salt));
        $this->assertStringNotContainsString($salt, (string) $page->getBody());
        $this->assertStringContainsString('magnetLinkMissing', (string) $page->getBody());
        $this->assertStringContainsString('.MagnetLinkAdmin-table', $this->styles('admin'));
    }

    #[Test]
    public function a_change_of_plain_links_rebuilds_the_formatter(): void
    {
        $text = 'Look: '.self::MAGNET;
        $cards = fn (): int => substr_count((string) $this->send($this->request('GET', '/api/posts/'.$this->postText($text)['post'], ['authenticatedAs' => self::ADMIN]))->getBody(), 'MagnetLink-placeholder');

        $this->assertSame(1, $cards());

        foreach ([['POST', ['tryhackx-magnet-link.autolink_enabled' => ''], 0], ['DELETE', ['keys' => ['tryhackx-magnet-link.autolink_enabled'], 'extensionId' => 'tryhackx-magnet-link'], 1]] as [$method, $json, $expected]) {
            $response = $this->send($this->request($method, '/api/settings', ['authenticatedAs' => self::ADMIN, 'json' => $json]));
            $this->assertSame(204, $response->getStatusCode(), (string) $response->getBody());
            $this->assertSame($expected, $cards(), $method);
        }
    }
}
