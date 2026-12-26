<?php

namespace TryHackX\MagnetLink;

use Flarum\Api\Context;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Resource\ForumResource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Frontend\Document;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use Flarum\Settings\Event\Deserializing;
use Flarum\Settings\Event\Reset;
use Flarum\Settings\Event\Saved;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Mail\Events\MessageSending;
use TryHackX\MagnetLink\Api\Controller;
use TryHackX\MagnetLink\Sort\MagnetClicksSort;
use TryHackX\MagnetLink\Sort\MagnetSeedersSort;

$bool = fn ($value): bool => (bool) $value;
$number = fn (int $default, int $least, int $most): \Closure => fn ($value): int => max($least, min($most, is_numeric($value) ? (int) $value : $default));
$oneOf = fn (string ...$values): \Closure => fn ($value): string => in_array($value, $values, true) ? $value : $values[0];

$settings = (new Extend\Settings())
    ->serializeToForum('magnetScraperEnabled', 'tryhackx-magnet-link.scraper_enabled', $bool)
    ->serializeToForum('magnetClickTracking', 'tryhackx-magnet-link.click_tracking', $bool)
    ->serializeToForum('magnetClickHint', 'tryhackx-magnet-link.click_hint', $bool)
    ->serializeToForum('magnetCopyAll', 'tryhackx-magnet-link.copy_all_enabled', $bool)
    ->serializeToForum('magnetTooltipEnabled', 'tryhackx-magnet-link.tooltip_enabled', $bool)
    ->serializeToForum('magnetTooltipShowPermissionErrors', 'tryhackx-magnet-link.tooltip_show_permission_errors', $bool)
    ->serializeToForum('magnetTooltipMaxConcurrent', 'tryhackx-magnet-link.tooltip_max_concurrent', $number(2, 1, 6))
    ->serializeToForum('magnetRenameEnabled', 'tryhackx-magnet-link.rename_enabled', $bool)
    ->serializeToForum('magnetCacheEnabled', 'tryhackx-magnet-link.cache_enabled', $bool)
    ->serializeToForum('magnetCacheTtl', 'tryhackx-magnet-link.cache_ttl', $number(300, 0, 86400))
    ->serializeToForum('magnetRefreshCooldown', 'tryhackx-magnet-link.refresh_cooldown', $number(30, 0, 86400))
    ->serializeToForum('magnetDesktopStyle', 'tryhackx-magnet-link.desktop_style', $oneOf('standard', 'mobile'))
    ->serializeToForum('magnetNameMaxLines', 'tryhackx-magnet-link.name_max_lines', $number(3, 1, 20))
    ->serializeToForum('magnetStatsJustify', 'tryhackx-magnet-link.stats_justify', $oneOf('space-between', 'space-around', 'center', 'flex-start'))
    ->serializeToForum('magnetInfoUrl', 'tryhackx-magnet-link.info_url_pattern', fn ($value): ?string => preg_match('#^https?://[^\s"\'<>]+\{hash\}#i', trim((string) $value)) === 1 ? trim($value) : null);

foreach ([
    'guest_visible' => false,
    'activated_only' => false,
    'autolink_enabled' => true,
    'rename_enabled' => true,
    'copy_all_enabled' => true,
    'click_hint' => true,
    'info_url_pattern' => '',
    'info_only_mine' => false,
    'my_tracker_hosts' => '',
    'desktop_style' => 'standard',
    'name_max_lines' => 3,
    'stats_justify' => 'space-between',
    'list_seeders' => false,
    'scraper_enabled' => true,
    'own_tracker' => '',
    'check_all' => false,
    'display_type' => 'average',
    'priority_trackers' => '',
    'scraper_host_allowlist' => '',
    'background_enabled' => false,
    'tooltip_enabled' => true,
    'tooltip_max_magnets' => 3,
    'tooltip_show_permission_errors' => true,
    'tooltip_scrape_budget' => 4,
    'tooltip_max_concurrent' => 2,
    'tooltip_max_trackers' => 0,
    'tooltip_tracker_timeout' => 0,
    'tracker_timeout' => 2,
    'max_trackers' => 0,
    'topic_scrape_budget' => 15,
    'scrape_max_concurrent' => Stats\TrackerScraper::DEFAULT_SLOTS,
    'scraper_max_redirects' => 0,
    'http_only' => false,
    'allow_private_trackers' => false,
    'cache_enabled' => true,
    'cache_ttl' => 300,
    'refresh_cooldown' => 30,
    'refresh_limit_count' => 10,
    'refresh_limit_window' => 600,
    'click_tracking' => true,
    'self_interval' => 1,
    'click_ip_days' => 30,
    'cleanup_unused' => false,
    'ban_enabled' => true,
    'ban_time' => 20,
    'ban_interval' => 10,
    'ban_interval_count' => 100,
    'token_scheme' => 1,
    'token_salt' => '',
] as $name => $default) {
    $settings->default('tryhackx-magnet-link.'.$name, $default);
}

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/resources/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/resources/less/admin.less')
        ->content(function (Document $document): void {
            $document->payload['magnetLinkMissing'] = array_values(array_filter(['sockets', 'curl'], fn (string $name): bool => ! extension_loaded($name)));
            $document->payload['magnetLinkMyTracker'] = resolve(Support\MyTracker::class)->found();
        }),

    new Extend\Locales(__DIR__.'/resources/locale'),

    $settings,

    (new Extend\ApiResource(ForumResource::class))
        ->fields(fn () => [
            Schema\Str::make('magnetAccess')
                ->get(fn (object $forum, Context $context): string => resolve(MagnetAccess::class)->of($context->getActor())),
        ]),

    (new Extend\ApiResource(DiscussionResource::class))
        ->fields(fn () => [
            Schema\Boolean::make('hasMagnetLinks')
                ->get(fn (Discussion $discussion): bool => (bool) $discussion->has_magnet_links),
            Schema\Integer::make('magnetSeeders')
                ->nullable()
                ->visible(fn (Discussion $discussion, Context $context): bool => $discussion->magnet_seeders !== null
                    && resolve(SettingsRepositoryInterface::class)->get('tryhackx-magnet-link.list_seeders')
                    && resolve(MagnetAccess::class)->of($context->getActor()) === MagnetAccess::OK)
                ->get(fn (Discussion $discussion): int => (int) $discussion->magnet_seeders),
        ])
        ->sorts(fn () => [
            MagnetClicksSort::of('magnetClicksTotal', 'sum')->descendingAlias('most_magnet_clicks')->ascendingAlias('least_magnet_clicks'),
            MagnetClicksSort::of('magnetClicksMax', 'max')->descendingAlias('most_magnet_clicks_single')->ascendingAlias('least_magnet_clicks_single'),
            MagnetClicksSort::of('magnetLastClicked', 'last')->descendingAlias('recently_magnet_clicked')->ascendingAlias('oldest_magnet_clicked'),
            MagnetSeedersSort::make('magnetSeeders')->descendingAlias('most_magnet_seeders')->ascendingAlias('least_magnet_seeders'),
        ]),

    (new Extend\Routes('api'))
        ->get('/magnet/info', 'magnet.cards', Controller\CardsController::class)
        ->get('/magnet/info/{token}', 'magnet.info', Controller\InfoController::class)
        ->get('/magnet/discussion/{discussionId}', 'magnet.discussion', Controller\DiscussionMagnetsController::class)
        ->post('/magnet/click', 'magnet.click', Controller\ClickController::class)
        ->post('/magnet/click-many', 'magnet.clickMany', Controller\ClickManyController::class)
        ->post('/magnet/rename', 'magnet.rename', Controller\RenameController::class)
        ->delete('/magnet/rename', 'magnet.rename.delete', Controller\RenameController::class)
        ->post('/magnet/reparse', 'magnet.reparse', Controller\ReparseController::class)
        ->post('/magnet/check', 'magnet.check', Controller\CheckTrackerController::class)
        ->get('/magnet/list', 'magnet.list', Controller\ListMagnetsController::class)
        ->get('/magnet/bans', 'magnet.bans', Controller\ListBansController::class)
        ->delete('/magnet/bans/{id}', 'magnet.bans.delete', Controller\ListBansController::class),

    (new Extend\Event())
        ->listen(Deserializing::class, function (Deserializing $event): void {
            unset($event->settings['tryhackx-magnet-link.token_salt']);
        })
        ->listen(Saved::class, Listener\RebuildFormatter::class)
        ->listen(Reset::class, Listener\RebuildFormatter::class)
        ->listen(Posted::class, Listener\SyncDiscussionMagnetFlag::class)
        ->listen(Revised::class, Listener\SyncDiscussionMagnetFlag::class)
        ->listen(Posted::class, Listener\EnsureMagnetRecords::class)
        ->listen(Revised::class, Listener\EnsureMagnetRecords::class)
        ->listen(MessageSending::class, Listener\HideMagnetsInEmails::class),

    (new Extend\Formatter())
        ->configure(Formatter\MagnetConfigurator::class)
        ->unparse(Formatter\HideMagnetsFromReader::class)
        ->render(Formatter\MagnetRenderer::class),

    (new Extend\Console())
        ->command(Console\CleanupCommand::class)
        ->command(Console\RefreshStatsCommand::class)
        ->command(Console\ReparseMagnetsCommand::class)
        ->command(Console\RetokenizeMagnetsCommand::class)
        ->command(Console\PruneMagnetClicksCommand::class)
        ->command(Console\PruneMagnetBansCommand::class)
        ->schedule(Console\CleanupCommand::class, function (Event $event): void {
            $event->dailyAt('04:10')->withoutOverlapping(60);
        })
        ->schedule(Console\RefreshStatsCommand::class, function (Event $event): void {
            $event->everyFiveMinutes()
                ->when(fn (): bool => resolve(SettingsRepositoryInterface::class)->get('tryhackx-magnet-link.background_enabled') && resolve(SettingsRepositoryInterface::class)->get('tryhackx-magnet-link.scraper_enabled'))
                ->withoutOverlapping(4);
        }),
];
