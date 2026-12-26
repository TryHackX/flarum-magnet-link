<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TryHackX\MagnetLink\Support\MagnetTags;

class MagnetTagsTest extends TestCase
{
    private const LINK = 'magnet:?xt=urn:btih:0123456789abcdef0123456789abcdef01234567';

    #[Test]
    public function links_come_in_order_once_and_without_markup(): void
    {
        $other = 'magnet:?xt=urn:btih:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA&amp;dn=B';
        $tag = fn (string $link, string $open = '[magnet]'): string => "<MAGNET><s>$open</s>$link<e>[/magnet]</e></MAGNET>";

        $this->assertSame(
            [self::LINK.'&dn=A', 'magnet:?xt=urn:btih:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA&dn=B'],
            MagnetTags::uris('<r><p>x '.$tag(self::LINK.'&amp;dn=A').$tag($other, '[magnet=1]').$tag(self::LINK.'&amp;dn=A').$tag('magnet:?dn=nothing').'</p></r>')
        );
    }

    #[Test]
    public function a_link_copied_from_the_source_of_a_page_is_the_same_link(): void
    {
        $this->assertSame([self::LINK.'&dn=A&tr=b'], MagnetTags::uris('<r><MAGNET>'.self::LINK.'&amp;amp;dn=A&amp;amp;tr=b</MAGNET></r>'));
    }

    #[Test]
    public function text_without_cards_and_broken_xml_have_no_links(): void
    {
        $this->assertSame([], MagnetTags::uris('<t>'.self::LINK.'</t>'));
        $this->assertSame([], MagnetTags::uris('<r><MAGNET>'.self::LINK.'</r>'));
    }

    #[Test]
    public function hashes_of_both_versions(): void
    {
        $v2 = str_repeat('ab', 32);

        $this->assertSame('0123456789ABCDEF0123456789ABCDEF01234567', MagnetTags::hash(self::LINK));
        $this->assertSame('6162636465666768696A6B6C6D6E6F7071727374', MagnetTags::hash('magnet:?xt=urn:btih:MFRGGZDFMZTWQ2LKNNWG23TPOBYXE43U'));
        $this->assertSame(strtoupper($v2), MagnetTags::hash("magnet:?xt=urn:btmh:1220$v2&dn=x"));
        $this->assertSame('0123456789ABCDEF0123456789ABCDEF01234567', MagnetTags::hash("magnet:?xt=urn:btmh:1220$v2&xt=urn:btih:0123456789abcdef0123456789abcdef01234567"));
        $this->assertNull(MagnetTags::hash('magnet:?xt=urn:btih:xyz'));
        $this->assertFalse(MagnetTags::isValid('http://x/?'.substr(self::LINK, 8)));
        $this->assertSame(
            ['0123456789ABCDEF0123456789ABCDEF01234567', '6162636465666768696A6B6C6D6E6F7071727374', strtoupper($v2)],
            MagnetTags::hashesIn('a '.self::LINK.' b BTIH:mfrggzdfmztwq2lknnwg23tpobyxe43u c urn:btmh:1220'.$v2.' d '.self::LINK)
        );
    }
}
