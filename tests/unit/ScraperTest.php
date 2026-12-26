<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Scrapeer\Scraper;

class ScraperTest extends TestCase
{
    private const HASH = '0123456789abcdef0123456789abcdef01234567';
    private const OTHER = 'ffffffffffffffffffffffffffffffffffffffff';

    /**
     * @param list<int>|null $udp numbers in the answer to a UDP question
     */
    private function engine(string $http = 'd5:filesdee', ?array $udp = null): Scraper
    {
        return new class($http, $udp) extends Scraper {
            public string $asked = '';

            private int $transaction = 0;

            private bool $connected = false;

            public function __construct(private string $http, private ?array $udp)
            {
            }

            protected function http_request($query, $host, $port)
            {
                $this->asked = $query;

                return $this->http;
            }

            protected function udp_create_connection($host, $port)
            {
                return socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
            }

            protected function udp_write($socket, $buffer)
            {
                $this->transaction = unpack('N', $buffer, 12)[1];
            }

            protected function udp_receive($socket, $length)
            {
                if ($this->udp === null) {
                    return false;
                }

                $answer = $this->connected ? pack('N*', 2, $this->transaction, ...$this->udp) : pack('N2', 0, $this->transaction).'12345678';
                $this->connected = true;

                return $answer;
            }
        };
    }

    public static function addresses(): array
    {
        $key = 'abcdefabcdefabcdefabcdefabcdefab';

        return [
            'the usual address' => ['http://t.example:6969/announce', 'http://t.example:6969/scrape?info_hash='],
            'a key in the path' => ["http://t.example/$key/announce", "http://t.example:80/$key/scrape?info_hash="],
            'a longer path' => ['https://a.example/x/announce', 'https://a.example:443/x/scrape?info_hash='],
            'a script with a key in the query' => ['http://a.example/tr/announce.php?passkey=abc', 'http://a.example:80/tr/scrape.php?passkey=abc&info_hash='],
            'the address of statistics' => ['http://127.0.0.1:6969/scrape', 'http://127.0.0.1:6969/scrape?info_hash='],
            'no path' => ['http://t.example:1', 'http://t.example:1/scrape?info_hash='],
            'an odd path' => ["http://t.example:1/$key/x", "http://t.example:1/$key/scrape?info_hash="],
        ];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function statistics_are_asked_for_at_the_right_address(string $tracker, string $expected): void
    {
        $engine = $this->engine();
        $engine->scrape([self::HASH], $tracker);

        $this->assertSame($expected.urlencode(hex2bin(self::HASH)), $engine->asked);
    }

    #[Test]
    public function one_http_question_covers_many_torrents(): void
    {
        $engine = $this->engine('d5:filesd20:'.hex2bin(self::HASH).'d8:completei3e10:downloadedi100e10:incompletei5eeee');

        $this->assertSame([self::HASH => ['seeders' => 3, 'completed' => 100, 'leechers' => 5]], $engine->scrape([self::HASH, self::OTHER], 'http://t.example/announce'));
        $this->assertSame(2, substr_count($engine->asked, 'info_hash='));
    }

    #[Test]
    public function anything_else_than_statistics_is_refused(): void
    {
        $this->expectExceptionMessage('Invalid scrape response');
        $this->engine('<html>')->scrape([self::HASH], 'http://t.example/announce');
    }

    #[Test]
    #[RequiresPhpExtension('sockets')]
    public function udp_numbers_are_read_also_without_seeders(): void
    {
        $this->assertSame(
            [self::HASH => ['seeders' => 0, 'completed' => 100, 'leechers' => 5]],
            $this->engine(udp: [0, 100, 5, 0, 0, 0])->scrape([self::HASH, self::OTHER], 'udp://t.example:1')
        );
    }

    #[Test]
    #[RequiresPhpExtension('sockets')]
    public function udp_silence_is_an_error(): void
    {
        $this->expectExceptionMessage('No answer');
        $this->engine()->scrape([self::HASH], 'udp://t.example:1');
    }

    #[Test]
    public function only_known_protocols_and_proper_hashes(): void
    {
        foreach ([['wss://t.example', self::HASH], ['http://t.example', 'abc'], ['t.example', self::HASH]] as [$tracker, $hash]) {
            try {
                $this->engine()->scrape([$hash], $tracker);
                $this->fail($tracker);
            } catch (\Exception $e) {
                $this->assertMatchesRegularExpression('/Unsupported|Invalid amount/', $e->getMessage());
            }
        }
    }
}
