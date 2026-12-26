<?php

namespace TryHackX\MagnetLink;

use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\MagnetLink\Model\MagnetLink;

class TokenRetokenizer
{
    public function __construct(private SettingsRepositoryInterface $settings, private MagnetMover $mover)
    {
    }

    public function isNeeded(): bool
    {
        $magnet = MagnetLink::query()->oldest('id')->first();

        return (int) $this->settings->get('tryhackx-magnet-link.token_scheme') < MagnetLink::TOKEN_SCHEME
            || ($magnet !== null && $magnet->token !== MagnetLink::generateToken($magnet->magnet_uri));
    }

    /**
     * @return array{int, int} changed tokens and joined rows
     */
    public function retokenize(): array
    {
        $this->settings->set('tryhackx-magnet-link.token_scheme', (string) MagnetLink::TOKEN_SCHEME);

        $merged = $this->joinCopies();
        $changed = 0;

        MagnetLink::query()->select(['id', 'token', 'magnet_uri'])->chunkById(200, function ($magnets) use (&$changed): void {
            foreach ($magnets as $magnet) {
                $token = MagnetLink::generateToken($magnet->magnet_uri);

                if ($token !== $magnet->token) {
                    MagnetLink::query()->whereKey($magnet->id)->toBase()->update(['token' => $token]);
                    $changed++;
                }
            }
        });

        return [$changed, $merged];
    }

    private function joinCopies(): int
    {
        $first = [];
        $merged = 0;

        MagnetLink::query()->select(['id', 'magnet_uri', 'click_count'])->chunkById(500, function ($magnets) use (&$first, &$merged): void {
            foreach ($magnets as $magnet) {
                $key = sha1($magnet->magnet_uri);

                if (isset($first[$key])) {
                    $this->mover->merge($magnet, MagnetLink::query()->findOrFail($first[$key]));
                    $merged++;
                }

                $first[$key] ??= $magnet->id;
            }
        });

        return $merged;
    }
}
