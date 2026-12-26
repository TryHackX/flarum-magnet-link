<?php

namespace TryHackX\MagnetLink\Formatter;

use DOMElement;
use Illuminate\Support\Collection;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use s9e\TextFormatter\Renderer;
use TryHackX\MagnetLink\Model\MagnetLink;
use TryHackX\MagnetLink\Support\MagnetTags;

class MagnetRenderer
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(Renderer $renderer, mixed $context, string $xml, ?ServerRequestInterface $request = null): string
    {
        if (stripos($xml, '<MAGNET') === false) {
            return $xml;
        }

        $document = MagnetTags::document($xml);

        if ($document === null) {
            return preg_replace('#<MAGNET\b[^>]*>.*?</MAGNET>#is', '<MAGNET token="invalid"/>', $xml) ?? '';
        }

        $tags = iterator_to_array($document->getElementsByTagName('MAGNET'), false);
        $magnets = $this->magnets(array_map(MagnetTags::uri(...), $tags));

        foreach ($tags as $tag) {
            /** @var DOMElement $tag */
            $token = $magnets->get(MagnetTags::uri($tag))?->token ?? 'invalid';
            $tag->replaceChildren();
            $tag->setAttribute('token', $token);
        }

        return substr($document->saveXML($document->documentElement), strlen('<root>'), -strlen('</root>'));
    }

    /**
     * @param array<int, string> $uris
     * @return Collection<string, MagnetLink> by link, without the links that are not proper ones
     */
    private function magnets(array $uris): Collection
    {
        try {
            return MagnetLink::ofUris($uris);
        } catch (\Throwable $e) {
            $this->logger->warning('[magnet-link] magnets of a post were not read: '.$e->getMessage());

            return new Collection();
        }
    }
}
