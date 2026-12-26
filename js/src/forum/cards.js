import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import extractText from 'flarum/common/utils/extractText';
import humanTime from 'flarum/common/utils/humanTime';
import { problem, t } from './utils/texts';

const NUMBERS = [
  ['seeders', 'seeds', 'fas fa-arrow-up'],
  ['leechers', 'leeches', 'fas fa-arrow-down'],
  ['completed', 'completed', 'fas fa-check'],
];
const ACCESS_ICONS = { guest_not_allowed: 'fas fa-lock', email_not_confirmed: 'fas fa-envelope', permission_denied: 'fas fa-ban' };
const OWN_TRACKER = '@own';

const logIn = () => app.modal.show(() => import('flarum/forum/components/LogInModal'));
const signUp = () => app.modal.show(() => import('flarum/forum/components/SignUpModal'));

const message = (type, icon, children) => (
  <div className={`MagnetLink-container MagnetLink-message MagnetLink-${type}`}>
    <span className="MagnetLink-icon">
      <Icon name={icon} />
    </span>
    <span className="MagnetLink-text">{children}</span>
  </div>
);

const text = (label, onclick) => (
  <Button className="Button Button--text MagnetLink-textButton" onclick={onclick}>
    {label}
  </Button>
);

const named = (label) => ({ title: extractText(label), 'aria-label': extractText(label) });

const button = (name, icon, label, attrs) => (
  <Button className={`Button Button--icon Button--link MagnetLink-${name}`} icon={icon} {...named(label)} {...attrs} />
);

const action = (handler) => (event) => {
  event.preventDefault();
  event.stopPropagation();
  handler();
};

export const loadingView = () => message('loading', 'fas fa-magnet', t('loading'));

export const invalidView = () => message('error', 'fas fa-exclamation-triangle', t('errors.invalid_magnet'));

export const failedView = (code, again) => message('error', 'fas fa-exclamation-triangle', [problem(code), ' ', text(t('try_again'), action(again))]);

export const accessView = (reason) =>
  message('guest', ACCESS_ICONS[reason], [
    t('errors.' + reason),
    reason === 'guest_not_allowed' ? [' ', text(t('login'), action(logIn))] : null,
    reason === 'guest_not_allowed' && app.forum.attribute('allowSignUp') ? [' ', t('or'), ' ', text(t('register'), action(signUp))] : null,
  ]);

function checkedView({ checked_at: at, sources, stale, error_type: error }, waiting) {
  const trackers = (sources || []).map((host) => (host === OWN_TRACKER ? extractText(t('own_tracker')) : host));
  const exact = app.translator.formatDateTime(dayjs(at), 'core.lib.datetime_formats.fullTime');
  const time = (
    <time datetime={at} title={[exact, ...trackers].join('\n')} data-humantime>
      {humanTime(at)}
    </time>
  );
  const silent = stale && !waiting && error && error !== 'busy';

  return (
    <span className={classList('MagnetLink-checked', silent && 'MagnetLink-checked--silent')}>
      {waiting ? <Icon name="fas fa-circle-notch fa-spin" /> : null}
      {[<span key={at}>{t(silent ? 'checked_silent' : 'checked', { time, word: <span className="MagnetLink-checkedWord" /> })}</span>]}
    </span>
  );
}

const problemView = (code) => (
  <div className="MagnetLink-info">
    <Icon name="fas fa-info-circle" />
    <span>{problem(code, 'no_response')}</span>
  </div>
);

function statsView(stats, waiting) {
  if (stats?.success) {
    return (
      <div className="MagnetLink-stats">
        {NUMBERS.map(([name, label, icon]) => (
          <span className={`MagnetLink-stat MagnetLink-${label}`}>
            <Icon name={icon} />
            <span>{t(label)}</span>
            <strong>{stats[name]}</strong>
          </span>
        ))}
        {stats.checked_at ? checkedView(stats, waiting) : null}
      </div>
    );
  }

  if (waiting) {
    return (
      <div className="MagnetLink-stats MagnetLink-stats--waiting">
        <Icon name="fas fa-circle-notch fa-spin" />
        <span>{t('checking')}</span>
      </div>
    );
  }

  return stats ? problemView(stats.error_type) : null;
}

/**
 * @param {object} card what is known about the magnet and what happens to it now
 * @param {{ open: Function, copy: Function, refresh: Function, rename: Function }} on
 */
export function magnetView(card, on) {
  const { data, canRename, waiting, refreshing, resting, copied, counted } = card;
  const name = data.custom_name || data.name || data.info_hash;
  const details = data.details !== false && app.forum.attribute('magnetInfoUrl');

  return (
    <div className="MagnetLink-container">
      <div className="MagnetLink-header">
        <span className="MagnetLink-icon">
          <Icon name="fas fa-magnet" />
        </span>
        <span className="MagnetLink-title">
          <a href="#" className="MagnetLink-name" title={name} onclick={action(on.open)}>
            {name}
          </a>
          {canRename ? button('rename', 'fas fa-pen', t('rename.tooltip'), { onclick: action(on.rename) }) : null}
        </span>
        {data.file_size_formatted ? (
          <span className="MagnetLink-size" title={extractText(t('size'))}>
            <Icon name="fas fa-hdd" />
            <span>{data.file_size_formatted}</span>
          </span>
        ) : null}
        {app.forum.attribute('magnetClickTracking') ? (
          <span className={classList('MagnetLink-clicks', counted && 'MagnetLink-clicks--updated')} title={extractText(t('clicks'))}>
            <Icon name="fas fa-mouse-pointer" />
            <span>{data.click_count}</span>
          </span>
        ) : null}
        <span className="MagnetLink-actions">
          {button('copy', copied ? 'fas fa-check' : 'fas fa-copy', t('copy_link'), { onclick: action(on.copy) })}
          <span className="sr-only" role="status">
            {copied ? t('copied') : ''}
          </span>
          {details ? (
            <a
              className="Button Button--icon Button--link MagnetLink-details"
              href={details.replace('{hash}', data.info_hash.toLowerCase())}
              target="_blank"
              rel="noopener"
              {...named(t('details'))}
            >
              <Icon name="fas fa-circle-info" className="Button-icon" />
            </a>
          ) : null}
          {app.forum.attribute('magnetScraperEnabled')
            ? button('refresh', classList('fas fa-sync-alt', refreshing && 'fa-spin'), t('refresh'), {
                onclick: action(on.refresh),
                'aria-disabled': refreshing || resting ? 'true' : null,
              })
            : null}
        </span>
      </div>
      {statsView(data.scrape, waiting)}
    </div>
  );
}

const small = (name, icon, value) => (
  <span className={'MagnetTooltip-' + name}>
    <Icon name={icon} /> {value}
  </span>
);

const tooltipMagnet = ({ name, custom_name: ownName, click_count: clicks, scrape }) => (
  <div className="MagnetTooltip-item">
    <div className="MagnetTooltip-name">
      <Icon name="fas fa-magnet" className="MagnetTooltip-magnet-icon" />
      <span>{ownName || name}</span>
    </div>
    <div className="MagnetTooltip-stats">
      {scrape?.success ? NUMBERS.map(([number, label, icon]) => small(label, icon, scrape[number])) : null}
      {scrape && !scrape.success ? small('info', 'fas fa-info-circle', problem(scrape.error_type, 'no_response')) : null}
      {app.forum.attribute('magnetClickTracking') ? small('clicks', 'fas fa-mouse-pointer', clicks) : null}
    </div>
  </div>
);

export const tooltipView = (magnets) => <div className="MagnetTooltip-content">{magnets.map(tooltipMagnet)}</div>;

export const tooltipLoadingView = () => <div className="MagnetTooltip-loading">{small('info', 'fas fa-circle-notch fa-spin', t('loading'))}</div>;

export const tooltipAccessView = (reason) => small('info', ACCESS_ICONS[reason], t('errors.' + reason));
