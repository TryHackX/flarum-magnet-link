<?php

namespace TryHackX\MagnetLink\Formatter;

use Flarum\Settings\SettingsRepositoryInterface;
use s9e\TextFormatter\Configurator;

class MagnetConfigurator
{
    private const PLAIN_LINK = '#magnet:\?(?=[^\s<>"\']*xt=urn:bt(?:ih|mh):)(?:'
        .'[^\s\[\]()<>"\'.,;:!?}]+'
        .'|[.,;:!?}]+(?=[^\s\[\]()<>"\'.,;:!?}]|\[(?!/)|\()'
        .'|\[(?!/)[^\s\[\]<>"\']*\]|\[(?!/|[^\s\[\]<>"\']*\])'
        .'|\([^\s()<>"\']*\)|\((?![^\s()<>"\']*\))|\)(?=[^\s\[\]()<>"\'.,;:!?}])'
        .')+#i';

    public function __construct(private SettingsRepositoryInterface $settings)
    {
    }

    public function __invoke(Configurator $configurator): void
    {
        unset($configurator->tags['MAGNET'], $configurator->BBCodes['MAGNET']);

        $tag = $configurator->tags->add('MAGNET');
        $tag->template = '<span class="MagnetLink" data-token="{@token}"><span class="MagnetLink-placeholder">Magnet</span></span>';
        $tag->rules->ignoreTags();

        $configurator->BBCodes->add('MAGNET')->forceLookahead = true;

        if ($this->settings->get('tryhackx-magnet-link.autolink_enabled')) {
            $configurator->Preg->match(self::PLAIN_LINK, 'MAGNET');
        }
    }
}
