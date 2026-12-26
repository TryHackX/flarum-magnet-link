<?php

namespace TryHackX\MagnetLink\Tests\integration;

use Scrapeer\Scraper;
use TryHackX\MagnetLink\Stats\TrackerScraper;

class FakeTrackers extends TrackerScraper
{
    /** @var array<string, array{int, int, int}|null> seeders, completed and leechers by host, null for silence */
    public static array $answers = [];

    /** @var list<string> */
    public static array $asked = [];

    protected function engine(bool $allowPrivate): Scraper
    {
        return new class() extends Scraper {
            public function scrape(array $infohashes, $tracker, $timeout = 2)
            {
                $host = parse_url($tracker, PHP_URL_HOST);
                FakeTrackers::$asked[] = $host;
                $answer = FakeTrackers::$answers[$host] ?? throw new \Exception('silence');

                return array_sum($answer) > 0 ? array_fill_keys($infohashes, array_combine(['seeders', 'completed', 'leechers'], $answer)) : [];
            }

            protected function http_request($query, $host, $port)
            {
            }

            protected function udp_create_connection($host, $port)
            {
            }
        };
    }
}
