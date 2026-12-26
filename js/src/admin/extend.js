import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import MagnetList from './components/MagnetList';
import OldPosts from './components/OldPosts';
import TrackerCheck from './components/TrackerCheck';
import { cleanupState, missingExtensions, support } from './notices';
import { PREFIX, t } from './utils';

const tab = (id, icon) => () => ({ id, icon, label: t('tabs.' + id) });
const section = (id, parent) => () => ({ id, tab: parent, label: t('sections.' + id) });

/**
 * @param {string|null} requires name of the switch without which the setting changes nothing
 */
const setting =
  (name, section, build = () => ({ type: 'boolean' }), requires = null) =>
  () => {
    const { type, ...more } = build(name);

    return {
      setting: PREFIX + name,
      section,
      label: t(`settings.${name}_label`),
      help: t(`settings.${name}_help`, { hash: '{hash}' }),
      ...(requires ? { type: PREFIX + 'depends', as: type, requires: PREFIX + requires } : { type }),
      ...more,
    };
  };

const number = (min, max) => () => ({ type: 'number', min, max });
const text = (placeholder) => () => ({ type: 'text', placeholder });
const lines = () => ({ type: 'textarea', rows: 3, placeholder: 'tracker.example.org' });
const select = (values) => (name) => ({
  type: 'select',
  options: Object.fromEntries(values.map((value) => [value, t(`settings.${name}_${value.replace('-', '_')}`)])),
  default: values[0],
});

export default [
  new Extend.Admin()
    .tab(tab('access', 'fas fa-user-check'), 50)
    .tab(tab('look', 'fas fa-palette'), 40)
    .tab(tab('stats', 'fas fa-signal'), 30)
    .tab(tab('advanced', 'fas fa-sliders-h'), 20)
    .tab(tab('magnets', 'fas fa-magnet'), 10)

    .section(section('who', 'access'), 50)
    .section(section('posts', 'access'), 40)
    .section(section('clicks', 'access'), 30)
    .section(section('card', 'look'), 50)
    .section(section('list', 'look'), 40)
    .section(section('trackers', 'stats'), 50)
    .section(section('check', 'stats'), 40)
    .section(section('time', 'advanced'), 50)
    .section(section('memory', 'advanced'), 40)
    .section(section('network', 'advanced'), 30)
    .section(section('counter', 'advanced'), 20)
    .section(section('cleanup', 'advanced'), 10)
    .section(section('magnets', 'magnets'), 50)

    .setting(setting('guest_visible', 'who'))
    .setting(setting('activated_only', 'who'))
    .setting(setting('autolink_enabled', 'posts'))
    .setting(setting('rename_enabled', 'posts'))
    .customSetting(() => <OldPosts />, undefined, 'posts')
    .setting(setting('click_tracking', 'clicks'))
    .setting(setting('self_interval', 'clicks', number(0, 3650), 'click_tracking'))
    .setting(setting('click_hint', 'clicks'))
    .setting(setting('copy_all_enabled', 'clicks'))

    .setting(setting('desktop_style', 'card', select(['standard', 'mobile'])))
    .setting(setting('name_max_lines', 'card', number(1, 20)))
    .setting(setting('stats_justify', 'card', select(['space-between', 'space-around', 'center', 'flex-start'])))
    .setting(setting('info_url_pattern', 'card', text('https://tracker.example.org/?hash={hash}')))
    .setting(setting('info_only_mine', 'card', undefined, 'info_url_pattern'))
    .setting(setting('my_tracker_hosts', 'card', () => ({ type: 'text', placeholder: (app.data.magnetLinkMyTracker || []).join(', ') }), 'info_only_mine'))
    .setting(setting('list_seeders', 'list'))
    .setting(setting('tooltip_enabled', 'list'))
    .setting(setting('tooltip_max_magnets', 'list', number(0, 50), 'tooltip_enabled'))
    .setting(setting('tooltip_show_permission_errors', 'list', undefined, 'tooltip_enabled'))

    .customSetting(missingExtensions, 100, 'trackers')
    .setting(setting('scraper_enabled', 'trackers'))
    .setting(setting('own_tracker', 'trackers', text('http://127.0.0.1:6969/scrape'), 'scraper_enabled'))
    .setting(setting('background_enabled', 'trackers', undefined, 'scraper_enabled'))
    .setting(setting('check_all', 'trackers', undefined, 'scraper_enabled'))
    .setting(setting('display_type', 'trackers', select(['average', 'average_max_downloads', 'max_all']), 'check_all'))
    .setting(setting('priority_trackers', 'trackers', lines, 'scraper_enabled'))
    .setting(setting('scraper_host_allowlist', 'trackers', lines, 'scraper_enabled'))
    .customSetting(() => <TrackerCheck />, undefined, 'check')

    .setting(setting('tracker_timeout', 'time', number(0, 30)))
    .setting(setting('max_trackers', 'time', number(0, 12)))
    .setting(setting('topic_scrape_budget', 'time', number(2, 30)))
    .setting(setting('scrape_max_concurrent', 'time', number(1, 32)))
    .setting(setting('tooltip_scrape_budget', 'time', number(2, 30), 'tooltip_enabled'))
    .setting(setting('tooltip_tracker_timeout', 'time', number(0, 30), 'tooltip_enabled'))
    .setting(setting('tooltip_max_trackers', 'time', number(0, 12), 'tooltip_enabled'))
    .setting(setting('tooltip_max_concurrent', 'time', number(1, 6), 'tooltip_enabled'))
    .setting(setting('cache_enabled', 'memory'))
    .setting(setting('cache_ttl', 'memory', number(0, 86400), 'cache_enabled'))
    .setting(setting('refresh_cooldown', 'memory', number(0, 86400)))
    .setting(setting('refresh_limit_count', 'memory', number(0, 1000)))
    .setting(setting('refresh_limit_window', 'memory', number(1, 86400)))
    .setting(setting('http_only', 'network'))
    .setting(setting('scraper_max_redirects', 'network', number(0, 5)))
    .setting(setting('allow_private_trackers', 'network'))
    .setting(setting('ban_enabled', 'counter'))
    .setting(setting('ban_interval_count', 'counter', number(1, 100000), 'ban_enabled'))
    .setting(setting('ban_interval', 'counter', number(1, 1440), 'ban_enabled'))
    .setting(setting('ban_time', 'counter', number(1, 43200), 'ban_enabled'))
    .setting(setting('click_ip_days', 'cleanup', number(0, 3650)))
    .setting(setting('cleanup_unused', 'cleanup'))
    .customSetting(cleanupState, undefined, 'cleanup')
    .customSetting(support, -10, 'cleanup')

    .customSetting(() => <MagnetList />, undefined, 'magnets')

    .permission(
      () => ({ icon: 'fas fa-magnet', label: t('permissions.view_magnet_links'), permission: 'tryhackx-magnet-link.viewMagnetLinks' }),
      'view',
      95
    ),
];
