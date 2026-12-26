<?php

namespace TryHackX\MagnetLink\Support;

use DOMDocument;
use DOMElement;
use TryHackX\MagnetLink\Model\MagnetLink;

final class MagnetTags
{
    private const V1 = '/xt=urn:btih:([a-f0-9]{40}|[a-z2-7]{32})/i';
    private const V2 = '/xt=urn:btmh:1220([a-f0-9]{64})/i';
    private const MOST_BYTES = 65535;

    /**
     * @return list<string>
     */
    public static function uris(string $xml): array
    {
        if (stripos($xml, '<MAGNET') === false) {
            return [];
        }

        $uris = array_map(self::uri(...), iterator_to_array(self::document($xml)?->getElementsByTagName('MAGNET') ?? []));

        return array_values(array_unique(array_filter($uris, self::isValid(...))));
    }

    /**
     * @return list<string>
     */
    public static function tokens(string $xml): array
    {
        return array_map(MagnetLink::generateToken(...), self::uris($xml));
    }

    public static function document(string $xml): ?DOMDocument
    {
        $document = new DOMDocument('1.0', 'UTF-8');

        return $document->loadXML('<root>'.$xml.'</root>', LIBXML_NOERROR | LIBXML_NOWARNING) ? $document : null;
    }

    public static function uri(DOMElement $tag): string
    {
        $text = '';

        foreach ($tag->childNodes as $child) {
            if (! in_array(strtolower($child->nodeName), ['s', 'e'], true)) {
                $text .= $child->textContent;
            }
        }

        return trim(html_entity_decode(trim($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function isValid(string $uri): bool
    {
        return str_starts_with($uri, 'magnet:?') && strlen($uri) <= self::MOST_BYTES && self::hash($uri) !== null;
    }

    /**
     * @return string|null 40 hexadecimal digits, or 64 when the torrent has only a hash of version 2
     */
    public static function hash(string $uri): ?string
    {
        if (preg_match(self::V1, $uri, $match) === 1) {
            return strlen($match[1]) === 32 ? self::base32ToHex($match[1]) : strtoupper($match[1]);
        }

        return preg_match(self::V2, $uri, $match) === 1 ? strtoupper($match[1]) : null;
    }

    /**
     * @return list<string> hashes of all magnet links in any text, also of those outside of a card
     */
    public static function hashesIn(string $text): array
    {
        preg_match_all('/btih:([a-f0-9]{40}|[a-z2-7]{32})|btmh:1220([a-f0-9]{64})/i', $text, $matches, PREG_SET_ORDER);

        return array_values(array_unique(array_map(
            fn (array $match): string => isset($match[2]) ? strtoupper($match[2]) : (strlen($match[1]) === 32 ? self::base32ToHex($match[1]) : strtoupper($match[1])),
            $matches
        )));
    }

    private static function base32ToHex(string $base32): string
    {
        $bits = '';

        foreach (str_split(strtoupper($base32)) as $char) {
            $bits .= str_pad(decbin((int) strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $char)), 5, '0', STR_PAD_LEFT);
        }

        return strtoupper(implode('', array_map(fn (string $byte): string => str_pad(dechex((int) bindec($byte)), 2, '0', STR_PAD_LEFT), str_split($bits, 8))));
    }
}
