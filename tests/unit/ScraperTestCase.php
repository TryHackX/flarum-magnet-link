<?php

namespace TryHackX\MagnetLink\Tests\unit;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Scrapeer\Scraper;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Stats\LastState;
use TryHackX\MagnetLink\Stats\OwnTracker;
use TryHackX\MagnetLink\Stats\ScrapeLimits;
use TryHackX\MagnetLink\Stats\TrackerList;
use TryHackX\MagnetLink\Stats\TrackerScraper;
use TryHackX\MagnetLink\Support\HostResolver;

/**
 * Trackers answer from $answers: numbers of seeders, completed and leechers by host, null for silence.
 */
abstract class ScraperTestCase extends TestCase
{
    protected const HASH = '0123456789abcdef0123456789abcdef01234567';

    protected Repository $cache;

    protected FakeSettings $settings;

    /** @var array<string, array{int, int, int}|null> */
    public array $answers = [];

    /** @var list<string> */
    public array $asked = [];

    protected function setUp(): void
    {
        $this->cache = new Repository(new ArrayStore());
        $this->settings = new FakeSettings();
    }

    protected function scraper(array $settings = []): TrackerScraper
    {
        $this->settings = new FakeSettings($settings);
        $hosts = $this->hosts();
        $last = $this->createStub(LastState::class);
        $own = new class($this->settings, $this->cache, $hosts, new NullLogger()) extends OwnTracker {
            public ScraperTestCase $test;

            protected function engine(): Scraper
            {
                return $this->test->engine();
            }
        };
        $own->test = $this;

        $scraper = new class($this->settings, $this->cache, new TrackerList($this->settings), $hosts, $own, $last, new NullLogger()) extends TrackerScraper {
            public ScraperTestCase $test;

            protected function engine(bool $allowPrivate): Scraper
            {
                return $this->test->engine();
            }
        };
        $scraper->test = $this;

        return $scraper;
    }

    protected function hosts(): HostResolver
    {
        return new class($this->cache) extends HostResolver {
            protected function lookup(string $host): array
            {
                return str_ends_with($host, '.internal') ? ['10.0.0.1'] : (str_ends_with($host, '.missing') ? [] : ['93.184.216.34']);
            }
        };
    }

    public function engine(): Scraper
    {
        return new class($this) extends Scraper {
            public function __construct(private ScraperTestCase $test)
            {
            }

            public function scrape(array $infohashes, $tracker, $timeout = 2)
            {
                $host = parse_url($tracker, PHP_URL_HOST);
                $this->test->asked[] = $host;
                $answer = $this->test->answers[$host] ?? throw new \Exception('silence');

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

    protected function magnet(string ...$hosts): MagnetLink
    {
        return (new MagnetLink())->forceFill([
            'id' => 1,
            'info_hash' => strtoupper(self::HASH),
            'magnet_uri' => 'magnet:?xt=urn:btih:'.self::HASH.'&dn=Test'.implode('', array_map(fn (string $host): string => '&tr='.urlencode('http://'.$host.'/announce'), $hosts)),
        ]);
    }

    protected function limits(int $seconds = 15): ScrapeLimits
    {
        return new ScrapeLimits($seconds, 12, 2);
    }

    /**
     * @return array<int, \Illuminate\Contracts\Cache\Lock> slots taken the way another worker would take them
     */
    protected function holdSlots(int $count): array
    {
        $locks = [];

        for ($i = 0; $i < $count; $i++) {
            $lock = $this->cache->getStore()->lock('tryhackx-magnet-link.scrape-slot.'.$i, 60);
            $this->assertTrue($lock->get());
            $locks[] = $lock;
        }

        return $locks;
    }
}
