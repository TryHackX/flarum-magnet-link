<?php

namespace TryHackX\MagnetLink\Formatter;

use Flarum\User\User;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\MagnetLink\Support\MagnetTags;

class HideMagnetsFromReader
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function __invoke(mixed $context, string $xml, ?User $viewer = null): string
    {
        if ($viewer === null || stripos($xml, '<MAGNET') === false) {
            return $xml;
        }

        $note = '['.$this->translator->trans('tryhackx-magnet-link.email.magnet_hidden').']';
        $document = MagnetTags::document($xml);

        if ($document === null) {
            return preg_replace('#<MAGNET\b[^>]*>.*?</MAGNET>#is', htmlspecialchars($note, ENT_XML1), $xml) ?? '';
        }

        foreach (iterator_to_array($document->getElementsByTagName('MAGNET'), false) as $tag) {
            $tag->replaceWith($note);
        }

        return substr($document->saveXML($document->documentElement), strlen('<root>'), -strlen('</root>'));
    }
}
