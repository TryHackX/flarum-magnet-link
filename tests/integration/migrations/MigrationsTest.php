<?php

namespace TryHackX\MagnetLink\Tests\integration\migrations;

use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use PHPUnit\Framework\Attributes\Test;
use TryHackX\MagnetLink\Tests\integration\MagnetTestCase;

class MigrationsTest extends MagnetTestCase
{
    /**
     * @param \Closure(Builder): void $do
     */
    private function withFreshDatabase(\Closure $do): void
    {
        $config = $this->database()->getConfig();

        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('MySQL and MariaDB only.');
        }

        $name = $config['database'].'_migrations';
        $manager = new Manager();
        $manager->addConnection(['database' => null] + $config, 'server');
        $server = $manager->getConnection('server');
        $server->statement("DROP DATABASE IF EXISTS `$name`");
        $server->statement("CREATE DATABASE `$name`");

        try {
            $manager->addConnection(['database' => $name, 'prefix' => 'fla_'] + $config, 'fresh');
            $schema = $manager->getConnection('fresh')->getSchemaBuilder();
            $schema->create('discussions', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('first_post_id')->nullable();
            });
            $schema->create('posts', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('discussion_id');
                $table->string('type', 100)->nullable();
                $table->text('content');
            });
            $schema->create('groups', fn (Blueprint $table) => $table->increments('id'));
            $schema->getConnection()->table('groups')->insert([['id' => 1], ['id' => 2], ['id' => 3], ['id' => 4]]);
            $schema->create('settings', function (Blueprint $table) {
                $table->string('key', 100)->primary();
                $table->text('value')->nullable();
            });
            $schema->create('group_permission', function (Blueprint $table) {
                $table->unsignedInteger('group_id');
                $table->string('permission', 100);
                $table->dateTime('created_at')->nullable();
                $table->primary(['group_id', 'permission']);
            });

            $do($schema);
        } finally {
            $server->statement("DROP DATABASE IF EXISTS `$name`");
        }
    }

    /**
     * @return list<string>
     */
    private static function files(string $from = '', string $to = '~'): array
    {
        return array_values(array_filter(glob(__DIR__.'/../../../migrations/*.php'), fn (string $file): bool => basename($file) >= $from && basename($file) < $to));
    }

    #[Test]
    public function every_migration_can_be_rolled_back(): void
    {
        $this->withFreshDatabase(function (Builder $schema): void {
            foreach (self::files() as $file) {
                (require $file)['up']($schema);
            }

            $this->assertTrue($schema->hasColumns('magnet_links', ['seeders', 'last_viewed_at']));

            foreach (array_reverse(self::files()) as $file) {
                (require $file)['down']($schema);
            }

            $this->assertSame(['id', 'first_post_id'], $schema->getColumnListing('discussions'));
            $this->assertFalse($schema->hasTable('magnet_post_clicks'));
            $this->assertFalse($schema->hasTable('magnet_links'));
        });
    }

    #[Test]
    public function clicks_from_the_previous_version_are_counted_and_nothing_is_lost(): void
    {
        $this->withFreshDatabase(function (Builder $schema): void {
            foreach (self::files(to: '2026_12') as $file) {
                (require $file)['up']($schema);
            }

            $db = $schema->getConnection();
            $uri = fn (int $i): string => 'magnet:?xt=urn:btih:'.str_repeat((string) $i, 40).'&dn=Film+[6.55+GiB]';
            $db->table('magnet_links')->insert(array_map(fn (int $i): array => ['id' => $i, 'token' => (string) $i, 'info_hash' => str_repeat((string) $i, 40), 'magnet_uri' => $uri($i), 'name' => 'Film [6 55 GiB]', 'click_count' => 9], [1, 2]));
            $db->table('posts')->insert(['id' => 6, 'discussion_id' => 1, 'type' => 'comment', 'content' => '<r><MAGNET><s>[magnet]</s>'.htmlspecialchars($uri(2)).'<e>[/magnet]</e></MAGNET></r>']);
            $click = fn (int $magnet, ?int $post, string $time): array => ['magnet_link_id' => $magnet, 'ip_address' => '10.0.0.1', 'post_id' => $post, 'click_time' => $time];
            $db->table('magnet_clicks')->insert([$click(1, 5, '2024-01-01 10:00:00'), $click(1, 5, '2024-01-03 10:00:00'), $click(2, 5, '2024-01-02 10:00:00'), $click(1, 6, '2024-01-02 10:00:00'), $click(1, null, '2024-01-09 10:00:00')]);

            foreach (self::files(from: '2026_12') as $file) {
                (require $file)['up']($schema);
            }

            $this->assertSame(
                [[5, 1, 2, '2024-01-03 10:00:00', false], [5, 2, 1, '2024-01-02 10:00:00', false], [6, 1, 1, '2024-01-02 10:00:00', false], [6, 2, 0, null, true]],
                $db->table('magnet_post_clicks')->orderBy('post_id')->orderBy('magnet_link_id')->get()->map(fn (object $row): array => [(int) $row->post_id, (int) $row->magnet_link_id, (int) $row->clicks, $row->last_clicked_at, (bool) $row->in_post])->all()
            );
            $this->assertSame(['Film [6.55 GiB]'], $db->table('magnet_links')->distinct()->pluck('name')->all());
            $this->assertNotContains(['ip_address'], array_column($schema->getIndexes('magnet_clicks'), 'columns'));

            $db->table('magnet_clicks')->where('id', 1)->update(['ip_address' => null]);
            $db->table('magnet_links')->insert(['token' => 'v2', 'info_hash' => str_repeat('a', 64), 'magnet_uri' => 'magnet:?v2']);

            foreach (array_reverse(self::files(from: '2026_12')) as $file) {
                (require $file)['down']($schema);
            }

            $this->assertSame([5, 2], [$db->table('magnet_clicks')->count(), $db->table('magnet_links')->count()]);
            $this->assertSame('0.0.0.0', $db->table('magnet_clicks')->where('id', 1)->value('ip_address'));
            $this->assertContains(['ip_address'], array_column($schema->getIndexes('magnet_clicks'), 'columns'));
        });
    }
}
