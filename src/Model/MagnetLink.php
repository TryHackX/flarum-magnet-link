<?php

namespace TryHackX\MagnetLink\Model;

use Flarum\Database\AbstractModel;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Support\Collection;
use TryHackX\MagnetLink\Support\MagnetTags;

/**
 * @property int $id
 * @property string $token
 * @property string $info_hash
 * @property string $magnet_uri
 * @property string|null $name
 * @property int $click_count
 * @property int|null $seeders
 * @property int|null $leechers
 * @property int|null $completed
 * @property \Carbon\Carbon|null $checked_at
 * @property string|null $checked_by
 * @property \Carbon\Carbon|null $asked_at
 * @property \Carbon\Carbon|null $last_viewed_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class MagnetLink extends AbstractModel
{
    public const TOKEN_SCHEME = 2;

    private const SEPARATORS = '/(?<!\d|\d\.)\d{1,3}\.\d{1,2}(?!\.?\d)(*SKIP)(*FAIL)|[_.]+/';

    protected $table = 'magnet_links';

    protected $fillable = ['token', 'info_hash', 'magnet_uri', 'name', 'click_count'];

    protected $casts = [
        'click_count' => 'integer',
        'seeders' => 'integer',
        'leechers' => 'integer',
        'completed' => 'integer',
        'checked_at' => 'datetime',
        'asked_at' => 'datetime',
        'last_viewed_at' => 'datetime',
    ];

    public $timestamps = true;

    public static function generateToken(string $magnetUri): string
    {
        $settings = resolve(SettingsRepositoryInterface::class);

        if ((int) $settings->get('tryhackx-magnet-link.token_scheme', 1) < self::TOKEN_SCHEME) {
            return hash('sha256', $magnetUri.config('app.key', 'flarum-magnet-salt'));
        }

        $salt = (string) $settings->get('tryhackx-magnet-link.token_salt', '');

        if ($salt === '') {
            $salt = bin2hex(random_bytes(32));
            $settings->set('tryhackx-magnet-link.token_salt', $salt);
        }

        return hash('sha256', $magnetUri.$salt);
    }

    /**
     * @param array<int, string> $uris
     * @return Collection<string, self> by link, in the given order; those that were not in the database are there now
     */
    public static function ofUris(array $uris): Collection
    {
        $uris = array_values(array_unique(array_filter($uris, MagnetTags::isValid(...))));
        $tokens = array_combine($uris, array_map(self::generateToken(...), $uris));
        $known = static::query()->whereIn('token', $tokens)->get()->keyBy('token');
        $new = array_filter($tokens, fn (string $token): bool => ! $known->has($token));

        if ($new !== []) {
            static::query()->upsert(array_map(fn (string $uri, string $token): array => [
                'token' => $token,
                'info_hash' => $hash = MagnetTags::hash($uri),
                'magnet_uri' => $uri,
                'name' => self::nameFromUri($uri) ?? $hash,
            ], array_keys($new), $new), ['token'], ['token']);

            $known = $known->union(static::query()->whereIn('token', $new)->get()->keyBy('token'));
        }

        return (new Collection($tokens))->map(fn (string $token): ?self => $known->get($token))->filter();
    }

    public static function findByToken(string $token): ?self
    {
        return static::where('token', $token)->first();
    }

    public static function nameFromUri(string $magnetUri): ?string
    {
        if (preg_match('/[&?]dn=([^&]+)/i', $magnetUri, $match) !== 1) {
            return null;
        }

        $name = self::cleanName(preg_replace(self::SEPARATORS, ' ', rawurldecode(str_replace('+', ' ', $match[1]))) ?? '');

        return mb_strlen($name) > 500 ? mb_substr($name, 0, 497).'...' : ($name === '' ? null : $name);
    }

    /**
     * @return string the name without control characters and without invisible ones at its ends, which may leave nothing
     */
    public static function cleanName(string $name): string
    {
        $name = preg_replace(['/\p{Cc}+/u', '/\s+/'], ' ', mb_scrub($name, 'UTF-8')) ?? '';

        return preg_replace('/^[\p{Cc}\p{Cf}\p{Z}]+|[\p{Cc}\p{Cf}\p{Z}]+$/u', '', $name) ?? '';
    }

    /**
     * @return list<string>
     */
    public function getTrackers(): array
    {
        preg_match_all('/[&?]tr(?:\.\d+)?=([^&]+)/i', $this->magnet_uri, $matches);

        return array_values(array_unique(array_map(urldecode(...), $matches[1])));
    }

    /**
     * @return int|null bytes
     */
    public function getFileSize(): ?int
    {
        return preg_match('/[&?]xl=(\d{1,15})(?:&|$)/i', $this->magnet_uri, $match) === 1 ? ((int) $match[1] ?: null) : null;
    }

    public function getFormattedFileSize(): ?string
    {
        $size = $this->getFileSize();

        if ($size === null) {
            return null;
        }

        $power = min(4, intdiv(strlen(decbin($size)) - 1, 10));

        return round($size / 1024 ** $power, 2).' '.['B', 'KiB', 'MiB', 'GiB', 'TiB'][$power];
    }
}
