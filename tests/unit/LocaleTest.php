<?php

namespace TryHackX\MagnetLink\Tests\unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

class LocaleTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * @return array<string, string>
     */
    private static function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];

        foreach ($tree as $key => $value) {
            $flat += is_array($value) ? self::flatten($value, "$prefix$key.") : ["$prefix$key" => (string) $value];
        }

        return $flat;
    }

    /**
     * @return array<string, string> without the name of the extension at the beginning of keys
     */
    private static function locale(string $code): array
    {
        return self::flatten(Yaml::parseFile(self::root()."/resources/locale/$code.yml")['tryhackx-magnet-link']);
    }

    private static function source(string $path): string
    {
        return (string) file_get_contents(self::root().'/'.$path);
    }

    /**
     * @return list<string> what the first group of the pattern finds
     */
    private static function find(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $found);

        return $found[1];
    }

    /**
     * @return list<string> the words in quotes of a list in the code
     */
    private static function words(string $pattern, string $text): array
    {
        return self::find("/'([^']+)'/", implode(' ', self::find($pattern, $text)));
    }

    public static function languages(): array
    {
        $codes = array_map(fn (string $path): string => basename($path, '.yml'), glob(self::root().'/resources/locale/*.yml'));

        return array_combine($codes, array_map(fn (string $code): array => [$code], $codes));
    }

    #[Test]
    #[DataProvider('languages')]
    public function every_language_has_the_same_keys_and_variables(string $code): void
    {
        $en = self::locale('en');
        $other = self::locale($code);
        $variables = function (string $text): array {
            $names = array_unique(self::find('/\{(\w+)(?:\}|, plural)/', $text));
            sort($names);

            return $names;
        };

        $this->assertSame(array_keys($en), array_keys($other));

        foreach ($en as $key => $text) {
            $this->assertNotSame('', trim($other[$key]), $key);
            $this->assertSame($variables($text), $variables($other[$key]), $key);
            $this->assertDoesNotMatchRegularExpression('/[–—]/u', $other[$key], $key);
        }
    }

    #[Test]
    public function every_text_is_used_and_every_used_text_exists(): void
    {
        $used = ['email.magnet_hidden'];
        $code = ['forum' => '', 'admin' => ''];

        foreach (array_keys($code) as $side) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root()."/js/src/$side", \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code[$side] .= file_get_contents($file->getPathname());
            }

            array_push($used, ...array_map(fn (string $key): string => "$side.$key", self::find("/\\bt\\(\\s*'([\\w.]*\\w)'(?!\\s*\\+)/", $code[$side])));
        }

        $add = function (string $group, array $keys) use (&$used): void {
            array_push($used, ...array_map(fn (string $key): string => $group.$key, $keys));
        };

        $add('forum.', self::find("/^  \\['\\w+', '(\\w+)', 'fas [\\w-]+'\\],$/m", $code['forum']));
        $add('forum.', preg_match_all("/t\\(silent \\? '(\\w+)' : '(\\w+)'/", $code['forum'], $found) ? [$found[1][0], $found[2][0]] : []);
        $add('forum.errors.', [...self::words('/const KNOWN = \[([^\]]+)\]/', $code['forum']), 'rename_failed']);
        $add('forum.refresh_limit.', ['cooldown', 'quota']);

        $panel = self::source('js/src/admin/extend.js');
        $add('admin.tabs.', self::find("/\\.tab\\(tab\\('(\\w+)'/", $panel));
        $add('admin.sections.', self::find("/\\.section\\(section\\('(\\w+)'/", $panel));

        foreach (self::find("/setting\\('(\\w+)'/", $panel) as $name) {
            $add("admin.settings.{$name}_", ['label', 'help']);
        }

        preg_match_all("/setting\\('(\\w+)', '\\w+', select\\(\\[([^\\]]+)\\]/", $panel, $selects, PREG_SET_ORDER);

        foreach ($selects as [, $name, $values]) {
            $add("admin.settings.{$name}_", array_map(fn (string $value): string => str_replace('-', '_', $value), self::find("/'([^']+)'/", $values)));
        }

        $check = self::source('src/Stats/TrackerCheck.php');
        $add('admin.check.', [...self::find("/=> '(\\w+)',\n/", $check), ...self::find("/'problem' => '(\\w+)'/", $check), 'no_sockets', 'no_curl', 'good']);
        $add('admin.missing.', self::words('/array_filter\(\[([^\]]+)\], fn \(string \$name\)/', self::source('extend.php')));
        $add('admin.cleanup.', self::find("/=> '(\\w+)',\n/", self::source('src/MagnetCleaner.php')));
        $add('admin.old_posts.', ['found', 'changed']);
        $add('admin.magnets.view_', self::words('/const VIEWS = \[([^\]]+)\]/', $code['admin']));
        $add('admin.magnets.sort_', array_map(fn (string $sort): string => ltrim($sort, '+-'), self::words('/const SORTS = \[([^\]]+)\]/', $code['admin'])));
        $add('admin.errors.', [...self::words('/const ERRORS = \[([^\]]+)\]/', $code['admin']), 'other']);

        $used = array_values(array_unique($used));
        $known = array_keys(self::locale('en'));

        $this->assertSame([], array_values(array_diff($used, $known)), 'used in the code, missing in the language files');
        $this->assertSame([], array_values(array_diff($known, $used)), 'in the language files, not used in the code');
    }
}
