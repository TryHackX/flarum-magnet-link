import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Select from 'flarum/common/components/Select';
import extractText from 'flarum/common/utils/extractText';
import humanTime from 'flarum/common/utils/humanTime';
import { errorText, request, t, topicUrl } from '../utils';

const VIEWS = ['all', 'dead', 'unused'];
const SORTS = ['-clicks', '-month', '-seeders', '-created', '+name'];

const choices = (group, values) => Object.fromEntries(values.map((value) => [value, extractText(t(`magnets.${group}_${value.replace(/^[+-]/, '')}`))]));

export default class MagnetList extends Component {
  oninit(vnode) {
    super.oninit(vnode);

    Object.assign(this, { filter: 'all', sort: SORTS[0], text: '', page: 1 });
    this.load();
    this.loadBans();
  }

  view() {
    return (
      <div className="MagnetLinkAdmin-magnets">
        <div className="MagnetLinkAdmin-actions">
          {this.select('filter', choices('view', VIEWS), t('magnets.view'))}
          {this.select('sort', choices('sort', SORTS), t('magnets.sort'))}
          <input
            className="FormControl"
            type="search"
            aria-label={extractText(t('magnets.search'))}
            placeholder={extractText(t('magnets.search'))}
            value={this.text}
            oninput={(event) => this.search(event.target.value)}
          />
        </div>
        {this.error ? (
          <div className="MagnetLinkAdmin-bad" role="alert">
            {this.error}
          </div>
        ) : null}
        {this.answer ? this.table(this.answer) : this.error ? null : <LoadingIndicator />}
        {this.bans?.length ? this.pauses() : null}
      </div>
    );
  }

  select(name, options, label) {
    return (
      <Select
        value={this[name]}
        options={options}
        aria-label={extractText(label)}
        onchange={(value) => {
          Object.assign(this, { [name]: value, page: 1 });
          this.load();
        }}
      />
    );
  }

  table({ total, page, pages, magnets }) {
    if (!magnets.length) return <p className="helpText">{t('magnets.nothing')}</p>;

    return [
      <div className={this.loading ? 'MagnetLinkAdmin-table MagnetLinkAdmin-table--loading' : 'MagnetLinkAdmin-table'}>
        <table>
          <thead>
            <tr>
              <th>{t('magnets.name')}</th>
              <th className="MagnetLinkAdmin-number">{t('magnets.week')}</th>
              <th className="MagnetLinkAdmin-number">{t('magnets.month')}</th>
              <th className="MagnetLinkAdmin-number">{t('magnets.clicks')}</th>
              <th className="MagnetLinkAdmin-number">{t('magnets.seeders')}</th>
              <th>{t('magnets.checked')}</th>
            </tr>
          </thead>
          <tbody>{magnets.map((magnet) => this.row(magnet))}</tbody>
        </table>
      </div>,
      <div className="MagnetLinkAdmin-actions">
        {pages > 1 ? this.turn('fas fa-chevron-left', t('magnets.previous'), page - 1, page <= 1) : null}
        <span>{t('magnets.count', { total, page, pages })}</span>
        {pages > 1 ? this.turn('fas fa-chevron-right', t('magnets.next'), page + 1, page >= pages) : null}
      </div>,
    ];
  }

  row({ name, info_hash: hash, topic, posts, week, month, clicks, seeders, checked_at: checked }) {
    return (
      <tr>
        <td>
          <div className="MagnetLinkAdmin-name" title={hash}>
            {name || hash}
          </div>
          {topic ? (
            <a href={topicUrl(topic)} target="_blank">
              {topic.title}
            </a>
          ) : (
            <span className="helpText">{t('magnets.no_post')}</span>
          )}
          {posts > 1 ? <span className="helpText"> {t('magnets.more_posts', { count: posts - 1 })}</span> : null}
        </td>
        <td className="MagnetLinkAdmin-number" data-label={extractText(t('magnets.week'))}>
          {week}
        </td>
        <td className="MagnetLinkAdmin-number" data-label={extractText(t('magnets.month'))}>
          {month}
        </td>
        <td className="MagnetLinkAdmin-number" data-label={extractText(t('magnets.clicks'))}>
          {clicks}
        </td>
        <td className="MagnetLinkAdmin-number" data-label={extractText(t('magnets.seeders'))}>
          {seeders ?? '?'}
        </td>
        <td data-label={extractText(t('magnets.checked'))}>{checked ? humanTime(checked) : t('magnets.never')}</td>
      </tr>
    );
  }

  turn(icon, label, page, disabled) {
    return (
      <Button
        className="Button Button--icon"
        icon={icon}
        title={extractText(label)}
        aria-label={label}
        disabled={disabled}
        onclick={() => {
          this.page = page;
          this.load();
        }}
      />
    );
  }

  pauses() {
    return (
      <div className="Form-group">
        <label>{t('magnets.pauses')}</label>
        <div className="helpText">{t('magnets.pauses_help')}</div>
        <ul className="MagnetLinkAdmin-list">
          {this.bans.map(({ id, until }) => (
            <li>
              {t('magnets.pause_until', { time: dayjs(until).format('LT') })}{' '}
              <Button className="Button Button--link" onclick={() => this.loadBans(id)}>
                {t('magnets.lift')}
              </Button>
            </li>
          ))}
        </ul>
      </div>
    );
  }

  search(text) {
    Object.assign(this, { text, page: 1 });
    clearTimeout(this.timer);
    this.timer = setTimeout(() => this.load(), 400);
  }

  async load() {
    const turn = (this.turnNumber = (this.turnNumber || 0) + 1);
    let answer = null;
    let error = null;

    this.loading = true;

    try {
      answer = await request('GET', 'list', { params: { view: this.filter, sort: this.sort, q: this.text.trim(), page: this.page } });
    } catch (e) {
      error = errorText(e);
    }

    if (turn !== this.turnNumber) return;

    Object.assign(this, { answer, error, loading: false });
    m.redraw();
  }

  async loadBans(lifted = null) {
    this.bans = (await request(lifted ? 'DELETE' : 'GET', lifted ? `bans/${lifted}` : 'bans').catch(() => ({ bans: this.bans }))).bans;
    m.redraw();
  }

  onremove(vnode) {
    super.onremove(vnode);
    clearTimeout(this.timer);
  }
}
