<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Model\MagnetLink;

class MagnetNameTest extends TestCase
{
    private const HASH = 'xt=urn:btih:0123456789abcdef0123456789abcdef01234567';

    private function nameOf(string $dn): ?string
    {
        return MagnetLink::nameFromUri('magnet:?' . self::HASH . '&dn=' . $dn . '&tr=udp%3A%2F%2Ftracker.example.org%3A6969');
    }

    #[Test]
    public function separators_become_spaces_and_dashes_stay(): void
    {
        $this->assertSame('Some Movie 2020 1080p x264-GRP', $this->nameOf('Some.Movie_2020+1080p%20x264-GRP'));
    }

    #[Test]
    public function long_multibyte_names_are_cut_by_characters_into_valid_utf8(): void
    {
        $name = $this->nameOf(str_repeat(rawurlencode('ą'), 600));

        $this->assertTrue(mb_check_encoding($name, 'UTF-8'), 'a byte cut used to split a character');
        $this->assertSame(500, mb_strlen($name));
        $this->assertStringEndsWith('ąą...', $name);
    }

    #[Test]
    public function invalid_utf8_and_control_characters_are_cleaned(): void
    {
        $this->assertSame('abc?def', $this->nameOf('abc%FFdef'));
        $this->assertSame('a b c', $this->nameOf('a%00b%0Ac'));
    }

    #[Test]
    public function quotes_are_kept_for_the_frontend_to_escape(): void
    {
        $this->assertSame('x" onmouseover="a', $this->nameOf('x%22%20onmouseover%3D%22a'));
    }

    #[Test]
    public function no_usable_name_is_null(): void
    {
        $this->assertNull($this->nameOf('%20%20'));
        $this->assertNull(MagnetLink::nameFromUri('magnet:?' . self::HASH));
        $this->assertNull($this->nameOf('%E2%80%8B%E2%80%8B'), 'only invisible characters');
    }

    #[Test]
    public function invisible_characters_go_away_only_at_the_ends(): void
    {
        $family = "\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}";

        $this->assertSame('Film', $this->nameOf('%C2%A0%E2%80%8BFilm%E2%80%8B'));
        $this->assertSame($family . ' x', $this->nameOf(rawurlencode($family) . '%20x'));
        $this->assertSame('x ' . $family, $this->nameOf('x%20' . rawurlencode($family)));
    }

    #[Test]
    public function dots_separate_words_but_not_the_parts_of_a_number(): void
    {
        $this->assertSame('Matrix (1999) [6.55 GiB]', $this->nameOf('Matrix%20%281999%29%20%5B6.55%20GiB%5D'));
        $this->assertSame('Sintel 2010 2160p DTS-HD MA 5.1 x265', $this->nameOf('Sintel.2010.2160p.DTS-HD.MA.5.1.x265'));
        $this->assertSame('Show S01E02 720p v1 2 3', $this->nameOf('Show.S01E02.720p.v1.2.3'));
        $this->assertSame('Shrek [700.00 MiB]', $this->nameOf('Shrek_%5B700.00+MiB%5D'));
    }

    #[Test]
    public function a_size_that_makes_no_sense_is_not_shown(): void
    {
        $size = fn (string $xl): ?string => (new MagnetLink(['magnet_uri' => 'magnet:?' . self::HASH . '&xl=' . $xl]))->getFormattedFileSize();

        $this->assertSame(['1 GiB', '6.55 GiB', '1 TiB', '512 B'], array_map($size, ['1073741824', '7033114624', '1099511627776', '512']));
        $this->assertSame([null, null], array_map($size, ['99999999999999999999999', '0']));
    }
}
